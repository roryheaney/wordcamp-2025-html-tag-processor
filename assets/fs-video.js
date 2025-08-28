(() => {
  // Find all videos that still need swapping (video[data-src] or source[data-src])
  function collectLazyVideos(root = document) {
    const set = new Set();
    root.querySelectorAll('video[data-src]').forEach(v => set.add(v));
    root.querySelectorAll('source[data-src]').forEach(s => {
      const v = s.closest('video');
      if (v) set.add(v);
    });
    return [...set];
  }

  // Move data-src -> src on <video> and <source>, then reload
  function swapSources(video) {
    if (!video) return;
    if (video.dataset.src) {
      video.src = video.dataset.src;
      video.removeAttribute('data-src');
    }
    video.querySelectorAll('source[data-src]').forEach(src => {
      src.src = src.dataset.src;
      src.removeAttribute('data-src');
    });
    if (typeof video.load === 'function') video.load();
  }

  // Start playback safely
  function playVideo(video) {
    if (!video) return;
    video.setAttribute('playsinline', '');
    video.controls = true;
    if (video.muted == null) video.muted = true; // safer autoplay on mobile
    const p = video.play();
    if (p && typeof p.catch === 'function') {
      p.catch(() => {});
    }
  }

  function init() {
    // 1) IntersectionObserver: swap sources near viewport
    const targets = [];

    collectLazyVideos().forEach(video => {
      const wrap = video.closest('.fs-video-wrap');
      targets.push(wrap || video);
    });

    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
          if (!entry.isIntersecting) return;
          const el = entry.target;
          const video = el.tagName === 'VIDEO' ? el : el.querySelector('video');
          swapSources(video);
          io.unobserve(el);
        });
      }, { rootMargin: '200px 0px' });

      targets.forEach(t => io.observe(t));
    } else {
      // Fallback: swap immediately
      collectLazyVideos().forEach(swapSources);
    }

    // 2) Delegated click: remove overlay and play
    document.addEventListener('click', (e) => {
      const btn = e.target.closest('.fs-video-overlay button');
      if (!btn) return;

      const overlay = btn.closest('.fs-video-overlay');
      const wrap = overlay?.closest('.fs-video-wrap');
      const video = wrap?.querySelector('video') || overlay?.nextElementSibling;

      swapSources(video); // ensure sources present
      overlay?.remove();
      playVideo(video);
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
