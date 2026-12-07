import { createFallbackCover, escapeHtml, formatScore, relevanceLabel, safeHttpUrl } from './formatters.js';
import { ICONS } from './icons.js';

export function resolveExternalLinks(anime, externalLinks = {}, baseOrigin = 'http://localhost') {
  const title = anime.title || anime.name || '';
  const cleanQuery = title.replace(/[:!?"]/g, '').trim();
  const samehadakuBase = (externalLinks.samehadaku_search || 'https://v2.samehadaku.how/').replace(/\?$/, '');
  const animePlanetBase = (externalLinks.anime_planet_search || 'https://www.anime-planet.com/anime/all').replace(/\?$/, '');

  const samehadakuFallback = `${samehadakuBase}?s=${encodeURIComponent(cleanQuery)}`;
  const animePlanetFallback = `${animePlanetBase}?name=${encodeURIComponent(title)}`;

  return {
    samehadakuUrl: safeHttpUrl(anime.samehadaku_url, samehadakuFallback, baseOrigin),
    animePlanetUrl: safeHttpUrl(anime.anime_planet_url, animePlanetFallback, baseOrigin),
    trailerUrl: safeHttpUrl(anime.trailer, '', baseOrigin),
  };
}

export function buildPosterCardHtml(anime, { isDuplicate = false, baseOrigin = 'http://localhost' } = {}) {
  const title = anime.title || anime.name;
  const fallback = createFallbackCover(title);
  const imageUrl = safeHttpUrl(anime.image, fallback, baseOrigin);
  const animeId = Number(anime.id);
  const score = formatScore(anime.score);
  const a11yAttrs = isDuplicate
    ? 'aria-hidden="true" tabindex="-1"'
    : `aria-label="Lihat detail ${escapeHtml(title)}"`;

  return `
    <button type="button" data-anime-id="${animeId}" ${a11yAttrs} class="cursor-pointer group relative block w-full rounded-2xl overflow-hidden aspect-[2/3] bg-slate-900 border border-slate-800/90 shadow-xl text-left">
      <img
        src="${escapeHtml(imageUrl)}"
        alt="${isDuplicate ? '' : escapeHtml(title)}"
        loading="lazy"
        data-fallback-src="${escapeHtml(fallback)}"
        class="w-full h-full object-cover opacity-85 group-hover:opacity-100 group-hover:scale-105 transition-all duration-300"
      />
      <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-transparent to-transparent opacity-80"></div>
      <div class="absolute bottom-2 left-2 right-2">
        <p class="text-[11px] font-bold text-white truncate">${escapeHtml(title)}</p>
        <span class="inline-flex items-center gap-1 text-[10px] text-cyan-300 font-semibold">${ICONS.star}<span>${score}</span></span>
      </div>
    </button>
  `;
}

export function buildAnimeCardHtml(
  anime,
  index,
  { showMatchAction = false, isActiveReference = false, externalLinks = {}, baseOrigin = 'http://localhost' } = {},
) {
  const title = anime.title || anime.name;
  const fallback = createFallbackCover(title);
  const imageUrl = safeHttpUrl(anime.image, fallback, baseOrigin);
  const badgeText = isActiveReference ? 'Acuan Match' : relevanceLabel(anime);
  const badgeClass = isActiveReference
    ? 'bg-violet-600/90 border-violet-300/60 text-white'
    : 'bg-slate-950/85 border-cyan-500/40 text-cyan-300';
  const cardBorderClass = isActiveReference
    ? 'border-violet-500/80 ring-2 ring-violet-500/40'
    : 'border-slate-800/90';
  const genreTags = (anime.genres || []).slice(0, 3).map(g =>
    `<span class="px-2.5 py-0.5 rounded-lg text-[11px] font-medium bg-slate-800/90 text-slate-300 border border-slate-700/70">${escapeHtml(g)}</span>`,
  ).join('');
  const { samehadakuUrl, animePlanetUrl } = resolveExternalLinks(anime, externalLinks, baseOrigin);
  const score = formatScore(anime.score);
  const metaParts = [anime.studio || anime.studios || 'Anime Series', anime.type, anime.year].filter(Boolean).join(' • ');

  const matchActionButton = showMatchAction
    ? `<button
        type="button"
        data-match-index="${index}"
        title="Tampilkan rekomendasi anime yang mirip dengan ${escapeHtml(title)}"
        class="inline-flex items-center gap-1 text-[11px] font-bold ${isActiveReference
          ? 'bg-violet-600 text-white border-violet-400/70'
          : 'bg-violet-950/80 hover:bg-violet-800 text-violet-200 hover:text-white border-violet-700/60'} px-2 py-1 rounded-lg border transition-colors"
      >
        ${ICONS.bolt}
        <span>Match</span>
      </button>`
    : '';

  return `
    <article
      data-card-anime-id="${Number(anime.id)}"
      class="anime-card group rounded-2xl bg-slate-900/90 border ${cardBorderClass} overflow-hidden flex flex-col justify-between"
    >
      <button
        type="button"
        data-anime-index="${index}"
        aria-label="Lihat detail ${escapeHtml(title)}"
        class="relative aspect-[2/3] w-full overflow-hidden bg-slate-950 text-left"
      >
        <img
          src="${escapeHtml(imageUrl)}"
          alt="${escapeHtml(title)}"
          loading="lazy"
          data-fallback-src="${escapeHtml(fallback)}"
          class="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
        />
        <div class="absolute inset-0 bg-gradient-to-t from-slate-950 via-slate-950/20 to-transparent opacity-90"></div>

        <div class="absolute top-3 left-3 px-2.5 py-1 rounded-xl backdrop-blur-md border text-xs font-bold shadow-lg ${badgeClass}">
          ${escapeHtml(badgeText)}
        </div>

        <div class="absolute top-3 right-3 inline-flex items-center gap-1 px-2.5 py-1 rounded-xl bg-slate-950/85 backdrop-blur-md border border-amber-500/40 text-amber-300 text-xs font-bold shadow-lg">
          ${ICONS.star}
          <span>${score}</span>
        </div>

        <div class="absolute bottom-3 left-3.5 right-3.5">
          <span class="text-[11px] font-medium text-violet-300 block mb-0.5 truncate">${escapeHtml(metaParts)}</span>
          <h3 class="text-base sm:text-lg font-bold text-white leading-snug line-clamp-2 group-hover:text-cyan-300 transition-colors">
            ${escapeHtml(title)}
          </h3>
        </div>
      </button>

      <div class="p-3 bg-slate-900/95 flex flex-col gap-2.5 border-t border-slate-800/70">
        <div class="flex flex-wrap gap-1">
          ${genreTags}
        </div>
        <div class="flex items-center justify-between gap-1.5">
          <div class="flex items-center gap-1.5">
            ${matchActionButton}
            <a
              href="${escapeHtml(samehadakuUrl)}"
              target="_blank"
              rel="noopener noreferrer"
              title="Nonton Streaming Sub Indo di Samehadaku"
              class="inline-flex items-center gap-1 text-[11px] font-bold text-rose-300 hover:text-white bg-rose-950/80 hover:bg-rose-900 px-2 py-1 rounded-lg border border-rose-800/60 transition-colors"
            >
              ${ICONS.play}
              <span>Nonton</span>
            </a>
          </div>
          <a
            href="${escapeHtml(animePlanetUrl)}"
            target="_blank"
            rel="noopener noreferrer"
            title="Buka Info di Anime-Planet"
            class="inline-flex items-center gap-1 text-[11px] font-medium text-cyan-400 hover:text-cyan-300 bg-cyan-950/60 px-2 py-1 rounded-lg border border-cyan-800/40 transition-colors shrink-0"
          >
            ${ICONS.external}
            <span>Info</span>
          </a>
        </div>
      </div>
    </article>
  `;
}

export function buildRecommendationItemHtml(anime, index, { baseOrigin = 'http://localhost' } = {}) {
  const title = anime.title || anime.name;
  const fallback = createFallbackCover(title);
  const imageUrl = safeHttpUrl(anime.image, fallback, baseOrigin);
  const badgeText = relevanceLabel(anime);
  const score = formatScore(anime.score);
  const metaParts = [anime.studio || anime.studios || 'Studio Jepang', anime.year].filter(Boolean).join(' • ');
  const genres = (anime.genres || []).slice(0, 2).map(g =>
    `<span class="px-2 py-0.5 rounded-md text-[10px] font-medium bg-slate-800/90 text-slate-300 border border-slate-700/70">${escapeHtml(g)}</span>`,
  ).join('');

  return `
    <article class="group flex gap-3 p-2.5 rounded-2xl bg-slate-950/75 hover:bg-slate-950 border border-slate-800/90 hover:border-cyan-500/50 transition-all">
      <button
        type="button"
        data-rec-index="${index}"
        aria-label="Lihat detail rekomendasi ${escapeHtml(title)}"
        class="flex flex-1 min-w-0 gap-3 text-left"
      >
        <img
          src="${escapeHtml(imageUrl)}"
          alt="${escapeHtml(title)}"
          loading="lazy"
          data-fallback-src="${escapeHtml(fallback)}"
          class="w-16 h-24 rounded-xl object-cover shrink-0 bg-slate-900 border border-slate-800 group-hover:scale-[1.03] transition-transform"
        />
        <div class="min-w-0 flex-1 flex flex-col justify-between py-0.5">
          <div>
            <div class="flex flex-wrap items-center gap-1.5 mb-1">
              <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                ${escapeHtml(badgeText)}
              </span>
              <span class="inline-flex items-center gap-0.5 text-[11px] font-bold text-amber-300">${ICONS.star}<span>${score}</span></span>
            </div>
            <h4 class="text-sm font-bold text-white leading-snug line-clamp-2 group-hover:text-cyan-300 transition-colors">
              ${escapeHtml(title)}
            </h4>
            <p class="text-[11px] text-slate-400 truncate mt-0.5">${escapeHtml(metaParts)}</p>
          </div>
          <div class="flex flex-wrap gap-1 mt-1.5">
            ${genres}
          </div>
        </div>
      </button>
    </article>
  `;
}
