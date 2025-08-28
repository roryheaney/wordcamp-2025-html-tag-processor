# FS Video Enhancements (HTML API)

For **core/video** blocks, this plugin adds two opt‑in features driven by CSS classes:

- **Lazy load** (`lazy-load`): Moves `src` → `data-src` on `<video>` and its `<source>` children and sets `preload="none"`. Client‑side JS later swaps sources back in when the video scrolls near the viewport (via `IntersectionObserver`).
- **Custom play overlay** (`has-custom-play-button`): Adds a full‑cover overlay using the video’s **poster** as a background with an accessible play button. Clicking swaps sources (if lazy), removes the overlay, and plays the video.

It uses WordPress’ **HTML API** (`WP_HTML_Tag_Processor` and `WP_HTML_Processor`) for server‑side parsing and safe attribute edits—**no regex**, no `DOMDocument`.

---

## Requirements

- **WordPress**: 6.5+ recommended (for `WP_HTML_Processor::create_fragment()`).  
  The plugin will still run on 6.2+ where `WP_HTML_Tag_Processor` exists; the overlay feature falls back to the tag processor for reading `poster` if the HTML processor is unavailable.
- **PHP**: 7.4+

---

## Installation

1. Upload the ZIP in **Plugins → Add New → Upload Plugin**.
2. Activate **FS Video Enhancements (HTML API)**.

> The plugin registers its assets (`fs-video.css`, `fs-video.js`) globally but only **enqueues** them if at least one `core/video` block on the page opts into a feature.

---

## Usage (Editor)

In the Block Editor, select a **Video** block → **Advanced** → **Additional CSS class(es)** and add:

- `lazy-load` — defers loading of the video and source files until near viewport.
- `has-custom-play-button` — shows an overlay play button with the poster image.

You can use either or both classes together.

---

## What happens under the hood

### Server-side (render time)

We hook **`render_block_core/video`** and process a **fragment** of HTML (the block’s markup):

1. **Flag scan (Tag Processor)**  
   Single pass over tags in the fragment to detect `lazy-load` and/or `has-custom-play-button`. This reads the **actual rendered HTML** (not the raw `attrs` string).

2. **Lazy-load mutation (Tag Processor)** *(if `lazy-load` is present)*  
   - Land on `<video>`: if it has `src`, move it to `data-src`, clear `src`, and set `preload="none"`.  
   - Walk **inside the same `<video>` only** by visiting closing tags (`'tag_closers' => 'visit'`) and tracking **depth**, then for each top‑level `<source>` move `src → data-src` and clear `src`.  
   - Serialize changes with `get_updated_html()`.

3. **Overlay composition (HTML Processor + wrap)** *(if `has-custom-play-button` is present)*  
   - Parse the **fragment** with `WP_HTML_Processor::create_fragment()` (starts in a `<body>` context—ideal for block output).  
   - `next_tag('video')` then `get_attribute('poster')`. If present, build the overlay HTML and **wrap** the original fragment as:  

     ```html
     <div class="fs-video-wrap">[overlay][original-html]</div>
     ```

   - Wrapping is **non-destructive**, easy to style, and doesn’t depend on any private “insert-before” API.

4. **Assets (enqueued once)**  
   - JS (`fs-video.js`) is enqueued whenever a page uses any feature.  
   - CSS (`fs-video.css`) is enqueued only when the overlay is used.  
   WordPress de‑duplicates by handle, so even with multiple `core/video` blocks, each asset is printed **once**.

### Client-side (view time)

- **IntersectionObserver** looks for videos still holding `data-src` and swaps `data-src` → `src` just before they scroll into view (`rootMargin: 200px`). Fallback: swap immediately if the API isn’t supported.
- **Delegated click** on `.fs-video-overlay button` removes the overlay, ensures sources are swapped, then sets `playsinline`, shows controls, and calls `video.play()`. Rejections (autoplay policies) are safely ignored.

---

## Why `create_fragment()`?

Block filters operate on **HTML fragments**. `create_fragment()` initializes the HTML Processor in a correct **BODY** parsing context, enabling reliable `next_tag()` and `get_attribute()` against snippet markup. It’s the officially supported entry—avoid manually invoking the constructor.

---

## Accessibility

- The overlay button carries a localized **ARIA label** (`esc_attr__`).  
- The video is switched to `controls = true` on click, and `playsinline` is set to avoid fullscreen hijacks on mobile.

---

## Security & Data Hygiene

- **Attribute writes** use `esc_url_raw()`; **HTML/CSS output** uses `esc_url()`.  
- Only the **Video** block is hooked. Feature activation depends on **class flags in the rendered fragment**.  
- No regex or XPath; attribute edits are performed via the HTML API to avoid brittle parsing.

---

## Performance

- Server-side passes are short and linear. The tag processor is **forward-only** and fast.  
- We re-instantiate processors after serialization because the HTML changed (don’t reuse cursors).  
- Client-side uses a single `IntersectionObserver` and a single **delegated** click listener for all instances.

---

## Customization

- **Flag classes**: currently `lazy-load` and `has-custom-play-button`. Edit the constants at the top of `fs_video_enhancements()` as needed.
- **Overlay styles**: adjust `assets/fs-video.css` for brand look and button size.
- **Observer threshold**: tweak `rootMargin` in `assets/fs-video.js`.
- **ARIA label**: change the string and text domain in the PHP `sprintf()` call.
- **Wrapper class**: change `.fs-video-wrap` in CSS and PHP if you want a different selector.

---

## Limitations / Notes

- There is **no public insert-before/after** API in the HTML Processor (private internals exist). Wrapping is the recommended public approach today.
- If a video has **no poster**, the overlay is skipped.
- Some mobile browsers require user interaction to start playback; the overlay click supplies that interaction.
- If a theme or plugin wraps the video with additional markup, the logic still works because it targets the fragment’s actual tags.

---

## Troubleshooting

- **Overlay not visible**: ensure the block has a **poster** and the `has-custom-play-button` class. Confirm `fs-video.css` is loading (view source).  
- **Video loads immediately**: ensure `lazy-load` is on the block, and check that the HTML shows `data-src` (not `src`) after render.  
- **No play on click**: check the console for errors; autoplay rejections are benign—controls remain enabled. Ensure the overlay wrapper contains the video.

---

## Changelog

- **1.0.0** — Initial release: lazy-load + custom overlay, conditional asset loading.

---

## License

GPL-2.0-or-later
