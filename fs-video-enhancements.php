<?php

/**
 * Plugin Name:  FS Video Enhancements (HTML API)
 * Plugin URI:   https://fancysquares.blog/
 * Description:  For core/video blocks: optional lazy-load (src→data-src) and optional custom play overlay using the poster image. Uses WP HTML API. Enqueues CSS/JS only when needed, and only once.
 * Version:      1.0.0
 * Author:       Rory Heaney
 * Author URI:   https://fancysquares.blog/
 * License:      GPL-2.0-or-later
 * Text Domain:  fs-video-enhancements
 */

defined('ABSPATH') || exit;

// -----------------------------
// Asset registration (once)
// -----------------------------
add_action('wp_enqueue_scripts', function () {
	wp_register_style(
		'fs-video-overlay',
		plugins_url('assets/fs-video.css', __FILE__),
		[],
		'1.0.0'
	);

	wp_register_script(
		'fs-video-overlay',
		plugins_url('assets/fs-video.js', __FILE__),
		[],
		'1.0.0',
		true
	);
});

// -----------------------------
// Render: core/video only
// -----------------------------
add_filter('render_block_core/video', 'fs_video_enhancements', 10, 2);

/**
 * Enhances core/video:
 * - "lazy-load" class: move src->data-src on <video> and top-level <source>, set preload="none".
 * - "has-custom-play-button" class: wrap with overlay using the poster image.
 * Conditionally enqueues JS/CSS (once per page by WP handle de-dup).
 */
function fs_video_enhancements($html, $block)
{
	if ($html === '' || ! class_exists('WP_HTML_Tag_Processor')) {
		return $html;
	}

	// Flags (set these via the block's Additional CSS class(es)).
	$overlay_flag_class = 'has-custom-play-button';
	$lazy_flag_class    = 'lazy-load';

	// Scan once for flags in the rendered fragment (Tag Processor).
	$has_custom_overlay = false;
	$has_lazy_loading   = false;

	$flag_scanner = new WP_HTML_Tag_Processor($html);
	while ($flag_scanner->next_tag()) {
		if (! $has_custom_overlay && $flag_scanner->has_class($overlay_flag_class)) {
			$has_custom_overlay = true;
		}
		if (! $has_lazy_loading && $flag_scanner->has_class($lazy_flag_class)) {
			$has_lazy_loading = true;
		}
		if ($has_custom_overlay && $has_lazy_loading) {
			break; // found both flags
		}
	}

	// If neither feature is used, do nothing (and don't enqueue assets).
	if (! $has_custom_overlay && ! $has_lazy_loading) {
		return $html;
	}

	// Enqueue assets ONCE per page (safe to call multiple times).
	// JS is needed for lazy-load swap and overlay click-to-play.
	wp_enqueue_script('fs-video-overlay');

	// CSS is only needed when overlay is used.
	if ($has_custom_overlay) {
		wp_enqueue_style('fs-video-overlay');
	}

	// (1) Lazy-load mutation (Tag Processor).
	if ($has_lazy_loading) {
		$tag_editor = new WP_HTML_Tag_Processor($html);

		if ($tag_editor->next_tag('video')) {
			$video_src = (string) $tag_editor->get_attribute('src');
			if ($video_src !== '') {
				$tag_editor->set_attribute('data-src', esc_url_raw($video_src));
				$tag_editor->set_attribute('src', '');
				$tag_editor->set_attribute('preload', 'none');
			}

			// Walk inside this <video> only and adjust <source> tags.
			$video_depth = 1;
			while ($tag_editor->next_tag(['tag_closers' => 'visit'])) {
				$current_tag = $tag_editor->get_tag();
				$is_closing  = $tag_editor->is_tag_closer();

				if ('VIDEO' === $current_tag) {
					$video_depth += $is_closing ? -1 : 1;
					if (0 === $video_depth) {
						break; // matching </video>
					}
					continue;
				}

				if ('SOURCE' === $current_tag && ! $is_closing && 1 === $video_depth) {
					$source_src = (string) $tag_editor->get_attribute('src');
					if ($source_src !== '') {
						$tag_editor->set_attribute('data-src', esc_url_raw($source_src));
						$tag_editor->set_attribute('src', '');
					}
				}
			}

			$html = $tag_editor->get_updated_html(); // commit lazy-load edits
		}
	}

	// (2) Custom play overlay (HTML Processor + non-destructive wrap).
	if ($has_custom_overlay) {
		$poster_url = '';

		if (class_exists('WP_HTML_Processor')) {
			$fragment_parser = WP_HTML_Processor::create_fragment($html); // fragment mode
			if ($fragment_parser && $fragment_parser->next_tag('video')) {
				$poster_url = (string) $fragment_parser->get_attribute('poster');
			}
		} else {
			// Fallback: Tag Processor can read attributes too.
			$attr_reader = new WP_HTML_Tag_Processor($html);
			if ($attr_reader->next_tag('video')) {
				$poster_url = (string) $attr_reader->get_attribute('poster');
			}
		}

		$poster_url = esc_url($poster_url);
		if ($poster_url) {
			$overlay_html = sprintf(
				'<div class="fs-video-overlay" style="background-image:url(\'%s\'); ">' .
					'<button type="button" class="fs-video-play" aria-label="%s"></button>' .
					'</div>',
				$poster_url,
				esc_attr__('Play video', 'fs-video-enhancements')
			);

			// Keep original <figure><video>…</video> intact.
			$html = '<div class="fs-video-wrap">' . $overlay_html . $html . '</div>';
		}
	}

	return $html;
}
