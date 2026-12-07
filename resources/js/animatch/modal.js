import { resolveExternalLinks } from './cards.js';
import { createFallbackCover, formatScore, relevanceLabel, safeHttpUrl } from './formatters.js';

export function createModalController({ externalLinks, onFindSimilar, onBeforeOpen }) {
  let modalTriggerElement = null;

  function close({ restoreFocus = true } = {}) {
    const modal = document.getElementById('detail-modal');
    if (modal.classList.contains('hidden')) return;

    modal.setAttribute('aria-hidden', 'true');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = '';

    if (restoreFocus && modalTriggerElement instanceof HTMLElement && modalTriggerElement.isConnected) {
      modalTriggerElement.focus();
    }

    modalTriggerElement = null;
  }

  function show(anime) {
    onBeforeOpen?.();

    const modal = document.getElementById('detail-modal');
    const title = anime.title || anime.name;
    const fallback = createFallbackCover(title);
    const badgeText = relevanceLabel(anime);

    const posterEl = document.getElementById('modal-poster');
    posterEl.onerror = function () {
      this.onerror = null;
      this.src = fallback;
    };
    posterEl.src = safeHttpUrl(anime.image, fallback, window.location.origin);
    posterEl.alt = `Poster ${title}`;

    document.getElementById('modal-match-badge').textContent = badgeText;
    document.getElementById('modal-score-value').textContent = formatScore(anime.score);
    document.getElementById('modal-year-badge').textContent = anime.year || 'Tahun N/A';

    const typeBadge = document.getElementById('modal-type-badge');
    if (typeBadge) {
      if (anime.type) {
        typeBadge.textContent = anime.type;
        typeBadge.classList.remove('hidden');
      } else {
        typeBadge.classList.add('hidden');
      }
    }

    document.getElementById('modal-title').textContent = title;
    document.getElementById('modal-studio').textContent = anime.studio || anime.studios || 'Studio tidak tersedia';
    document.getElementById('modal-episodes').textContent = anime.episodes || 'Episode tidak tersedia';
    document.getElementById('modal-synopsis').textContent = anime.synopsis || 'Sinopsis belum tersedia.';

    const modalGenres = document.getElementById('modal-genres');
    modalGenres.replaceChildren(...(anime.genres || []).map(genre => {
      const badge = document.createElement('span');
      badge.className = 'px-3 py-1 rounded-xl text-xs font-semibold bg-violet-500/15 text-violet-300 border border-violet-500/30';
      badge.textContent = genre;

      return badge;
    }));

    const { samehadakuUrl, animePlanetUrl, trailerUrl } = resolveExternalLinks(
      anime,
      externalLinks,
      window.location.origin,
    );

    const samehadakuBtn = document.getElementById('modal-samehadaku-btn');
    if (samehadakuBtn) {
      samehadakuBtn.href = samehadakuUrl;
    }

    const apBtn = document.getElementById('modal-anime-planet-btn');
    if (apBtn) {
      apBtn.href = animePlanetUrl;
    }

    const trailerBtn = document.getElementById('modal-trailer-btn');
    if (trailerBtn) {
      if (trailerUrl) {
        trailerBtn.href = trailerUrl;
        trailerBtn.classList.remove('hidden');
        trailerBtn.classList.add('flex');
      } else {
        trailerBtn.href = '#';
        trailerBtn.classList.add('hidden');
        trailerBtn.classList.remove('flex');
      }
    }

    const findBtn = document.getElementById('modal-find-similar-btn');
    findBtn.onclick = () => {
      close({ restoreFocus: false });
      onFindSimilar(anime);
    };

    modalTriggerElement = document.activeElement;
    modal.setAttribute('aria-hidden', 'false');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';
    window.requestAnimationFrame(() => document.getElementById('modal-close-btn').focus());
  }

  function bindGlobalHandlers() {
    document.querySelectorAll('[data-modal-close]').forEach(button => {
      button.addEventListener('click', () => close());
    });

    document.addEventListener('keydown', e => {
      const modal = document.getElementById('detail-modal');
      if (modal.classList.contains('hidden')) return;

      if (e.key === 'Escape') {
        e.preventDefault();
        close();
        return;
      }

      if (e.key !== 'Tab') return;

      const focusableElements = [...document.getElementById('modal-panel').querySelectorAll(
        'a[href]:not(.hidden), button:not([disabled]):not(.hidden), [tabindex]:not([tabindex="-1"])',
      )];
      if (focusableElements.length === 0) return;

      const firstElement = focusableElements[0];
      const lastElement = focusableElements[focusableElements.length - 1];

      if (e.shiftKey && document.activeElement === firstElement) {
        e.preventDefault();
        lastElement.focus();
      } else if (!e.shiftKey && document.activeElement === lastElement) {
        e.preventDefault();
        firstElement.focus();
      }
    });
  }

  return { show, close, bindGlobalHandlers };
}
