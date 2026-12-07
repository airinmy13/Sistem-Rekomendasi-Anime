/**
 * Pure formatting and sanitization helpers shared by the AniMatch UI.
 */

const HTML_ESCAPE_MAP = {
  '&': '&amp;',
  '<': '&lt;',
  '>': '&gt;',
  '"': '&quot;',
  "'": '&#39;',
};

export function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, char => HTML_ESCAPE_MAP[char]);
}

export function safeHttpUrl(value, fallback = '', baseOrigin = 'http://localhost') {
  if (!value) {
    return fallback;
  }

  try {
    const url = new URL(String(value), baseOrigin);

    return ['http:', 'https:'].includes(url.protocol) ? url.href : fallback;
  } catch {
    return fallback;
  }
}

export function formatScore(score) {
  if (score === null || score === undefined || score === '') {
    return 'N/A';
  }

  const numeric = Number(score);

  return Number.isFinite(numeric) ? numeric.toFixed(2) : 'N/A';
}

export function relevanceLabel(anime) {
  const matchScore = Number(anime?.matchScore);

  if (anime?.matchScore !== null && anime?.matchScore !== undefined && Number.isFinite(matchScore)) {
    return `${Math.round(matchScore)}% Match`;
  }

  const genreMatchScore = Number(anime?.genreMatchScore);

  if (anime?.genreMatchScore !== null && anime?.genreMatchScore !== undefined && Number.isFinite(genreMatchScore)) {
    return `${Math.round(genreMatchScore)}% Genre`;
  }

  return anime?.dataSource === 'jikan' ? 'Jikan API' : 'Dataset Lokal';
}

export function createFallbackCover(title, color1 = '#8B5CF6', color2 = '#06B6D4') {
  const rawTitle = String(title || 'Anime').trim() || 'Anime';
  const truncatedTitle = rawTitle.length > 20 ? `${rawTitle.slice(0, 19)}…` : rawTitle;
  const safeTitle = escapeHtml(truncatedTitle);
  const svg = `
    <svg xmlns="http://www.w3.org/2000/svg" width="400" height="600" viewBox="0 0 400 600">
      <defs>
        <linearGradient id="g" x1="0%" y1="0%" x2="100%" y2="100%">
          <stop offset="0%" stop-color="${color1}" stop-opacity="0.85"/>
          <stop offset="100%" stop-color="${color2}" stop-opacity="0.9"/>
        </linearGradient>
      </defs>
      <rect width="400" height="600" fill="#0F172A"/>
      <rect width="400" height="600" fill="url(#g)" opacity="0.35"/>
      <circle cx="320" cy="100" r="120" fill="${color1}" opacity="0.25"/>
      <circle cx="80" cy="500" r="140" fill="${color2}" opacity="0.2"/>
      <rect x="28" y="28" width="344" height="544" rx="20" fill="none" stroke="rgba(255,255,255,0.18)" stroke-width="2"/>
      <text x="50%" y="48%" dominant-baseline="middle" text-anchor="middle" fill="#F8FAFC" font-family="Instrument Sans, ui-sans-serif, system-ui, sans-serif" font-weight="700" font-size="24">${safeTitle}</text>
      <text x="50%" y="55%" dominant-baseline="middle" text-anchor="middle" fill="#94A3B8" font-family="Instrument Sans, ui-sans-serif, system-ui, sans-serif" font-weight="600" font-size="14">ANIMATCH COVER</text>
    </svg>
  `;

  return `data:image/svg+xml;charset=UTF-8,${encodeURIComponent(svg)}`;
}
