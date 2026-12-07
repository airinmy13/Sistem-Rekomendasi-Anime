import { apiUrl as buildApiUrl, recommendationUrl as buildRecommendationUrl } from './animatch/api-routes.js';
import { buildAnimeCardHtml, buildPosterCardHtml, buildRecommendationItemHtml } from './animatch/cards.js';
import { closeAllFilterDropdowns, initFilterDropdowns, setDropdownValue } from './animatch/dropdowns.js';
import { createFallbackCover, escapeHtml, formatScore, safeHttpUrl as buildSafeHttpUrl } from './animatch/formatters.js';
import { ICONS } from './animatch/icons.js';
import { createModalController } from './animatch/modal.js';
import { buildUrlQuery, parseUrlState } from './animatch/url-state.js';

const bootstrapElement = document.getElementById('anime-bootstrap');

if (!(bootstrapElement instanceof HTMLScriptElement)) {
  throw new Error('AniMatch bootstrap data is missing.');
}

let bootstrapData;

try {
  bootstrapData = JSON.parse(bootstrapElement.textContent || '{}');
} catch (error) {
  throw new Error('AniMatch bootstrap data is invalid.', { cause: error });
}

const INITIAL_ANIME = Array.isArray(bootstrapData.anime) ? bootstrapData.anime : [];
const INITIAL_BROWSE = bootstrapData.initialBrowse && Array.isArray(bootstrapData.initialBrowse.data)
  ? bootstrapData.initialBrowse
  : null;
const EXTERNAL_LINKS = Object.freeze(bootstrapData.externalLinks || {});
const API_ROUTES = Object.freeze(bootstrapData.routes || {});

const FALLBACK_DATASET = [
  {
    id: 52991,
    title: "Frieren: Beyond Journey's End",
    name: "Frieren: Beyond Journey's End",
    year: 2023,
    type: 'TV',
    score: 9.3,
    studio: 'Madhouse',
    episodes: '28 Episode',
    genres: ['Adventure', 'Drama', 'Fantasy'],
    dataSource: 'local',
    image: 'https://cdn.myanimelist.net/images/anime/1015/138006l.jpg',
    anime_planet_url: 'https://www.anime-planet.com/anime/all?name=Frieren%3A+Beyond+Journey%27s+End',
    synopsis: 'Setelah mengalahkan Raja Iblis bersama kelompok pahlawannya, penyihir elf Frieren memulai perjalanan baru untuk memahami arti kehidupan manusia dan kenangan bersama rekan-rekannya.',
  },
];

const ANIME_DATASET = INITIAL_ANIME.length > 0 ? INITIAL_ANIME : FALLBACK_DATASET;
const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const SORT_LABELS = {
  score: 'Rating Tertinggi',
  popular: 'Paling Populer',
  newest: 'Rilis Terbaru',
};

function apiUrl(routeName, query = {}) {
  return buildApiUrl(API_ROUTES, routeName, query, window.location.origin);
}

function recommendationUrl(animeId) {
  return buildRecommendationUrl(API_ROUTES, animeId, window.location.origin);
}

function safeHttpUrl(value, fallback = '') {
  return buildSafeHttpUrl(value, fallback, window.location.origin);
}

function announceStatus(message) {
  const statusEl = document.getElementById('app-status');
  statusEl.textContent = '';
  window.requestAnimationFrame(() => {
    statusEl.textContent = message;
  });
}

function scrollToResults() {
  document.getElementById('recommendations-section').scrollIntoView({
    behavior: prefersReducedMotion ? 'auto' : 'smooth',
  });
}

function showErrorBanner(message) {
  const banner = document.getElementById('error-banner');
  document.getElementById('error-text').textContent = message;
  banner.classList.remove('hidden');
}

function hideErrorBanner() {
  document.getElementById('error-banner').classList.add('hidden');
}

function bindImageFallbacks(container) {
  container.querySelectorAll('img[data-fallback-src]').forEach(image => {
    const applyFallback = () => {
      image.src = image.dataset.fallbackSrc;
      image.removeAttribute('data-fallback-src');
    };

    image.addEventListener('error', applyFallback, { once: true });

    if (image.complete && image.naturalWidth === 0) {
      applyFallback();
    }
  });
}

function syncBrowserUrl(state, { push = false } = {}) {
  const query = buildUrlQuery(state);
  const nextPath = `${window.location.pathname}${query}`;
  const currentPath = `${window.location.pathname}${window.location.search}`;

  if (nextPath === currentPath) return;

  if (push) {
    window.history.pushState(state, '', nextPath);
  } else {
    window.history.replaceState(state, '', nextPath);
  }
}

// ==================== STATE MANAGEMENT ====================
let currentDisplayedList = [];
let currentRecommendationList = [];
let currentSearchQuery = '';
let currentViewMode = 'browse';
let recommendationRequestId = 0;
let recommendationController = null;

const browseState = {
  genre: 'All',
  type: 'All',
  sort: 'score',
  page: 1,
  lastPage: 1,
  total: 0,
  isLoading: false,
  requestId: 0,
};

const searchInput = document.getElementById('anime-search-input');
const searchSubmitButton = document.getElementById('search-submit-btn');
const dropdown = document.getElementById('autocomplete-dropdown');

const modal = createModalController({
  externalLinks: EXTERNAL_LINKS,
  onBeforeOpen: () => closeAllFilterDropdowns(),
  onFindSimilar: anime => {
    const isInCurrentSearchResults = currentViewMode === 'split'
      && currentDisplayedList.some(item => Number(item.id) === Number(anime.id));

    searchInput.value = anime.title || anime.name;
    selectReferenceAnime(anime, {
      keepSearchResults: isInCurrentSearchResults,
      resultsList: isInCurrentSearchResults ? null : [anime],
      updateUrl: true,
      pushHistory: true,
    });
    window.requestAnimationFrame(() => document.getElementById('section-title').focus());
  },
});

function clearGenrePills() {
  document.querySelectorAll('.genre-pill').forEach(btn => {
    btn.setAttribute('aria-pressed', 'false');
    btn.classList.remove('active', 'bg-[#8B5CF6]', 'text-white', 'border-violet-400/50', 'shadow-md', 'shadow-violet-500/25');
    btn.classList.add('bg-slate-800/80', 'text-slate-300', 'border-slate-700/70');
  });
}

function setGenrePillActive(genre) {
  document.querySelectorAll('.genre-pill').forEach(btn => {
    const isActive = btn.dataset.genre === genre;
    btn.setAttribute('aria-pressed', String(isActive));

    if (isActive) {
      btn.classList.remove('bg-slate-800/80', 'text-slate-300', 'border-slate-700/70');
      btn.classList.add('active', 'bg-[#8B5CF6]', 'text-white', 'border-violet-400/50', 'shadow-md', 'shadow-violet-500/25');
    } else {
      btn.classList.remove('active', 'bg-[#8B5CF6]', 'text-white', 'border-violet-400/50', 'shadow-md', 'shadow-violet-500/25');
      btn.classList.add('bg-slate-800/80', 'text-slate-300', 'border-slate-700/70');
    }
  });
}

function syncToolbarControls() {
  setDropdownValue('genre', browseState.genre);
  setDropdownValue('type', browseState.type);
  setDropdownValue('sort', browseState.sort);

  const resetBtn = document.getElementById('toolbar-reset-btn');
  const hasNonDefaultFilter = browseState.genre !== 'All'
    || browseState.type !== 'All'
    || browseState.sort !== 'score';
  if (resetBtn) {
    resetBtn.classList.toggle('hidden', !hasNonDefaultFilter);
  }
}

function updateBrowseHeading() {
  const sortLabel = SORT_LABELS[browseState.sort] || SORT_LABELS.score;
  const parts = [];

  if (browseState.genre !== 'All') parts.push(`Genre ${browseState.genre}`);
  if (browseState.type !== 'All') parts.push(`Tipe ${browseState.type}`);

  if (parts.length === 0) {
    document.getElementById('section-kicker').textContent = `Eksplorasi Dataset Lokal • ${sortLabel}`;
    document.getElementById('section-title').textContent = `Anime ${sortLabel}`;
    document.getElementById('section-subtitle').textContent = `Menampilkan anime dari seluruh dataset lokal diurutkan berdasarkan ${sortLabel.toLowerCase()}.`;
  } else {
    document.getElementById('section-kicker').textContent = `Filter Aktif • ${parts.join(' • ')}`;
    document.getElementById('section-title').textContent = `Anime ${parts.join(' - ')}`;
    document.getElementById('section-subtitle').textContent = `Menampilkan hasil terkurasi (${sortLabel.toLowerCase()}) dari seluruh dataset lokal.`;
  }
}

function setWorkspaceMode(mode) {
  currentViewMode = mode;

  const layout = document.getElementById('results-layout');
  const leftCol = document.getElementById('search-results-column');
  const grid = document.getElementById('anime-grid');
  const sidebar = document.getElementById('recommendation-sidebar');
  const mobileJump = document.getElementById('mobile-recommendations-jump');
  const refBox = document.getElementById('active-reference-box');
  const toolbar = document.getElementById('browse-toolbar');

  if (mode === 'split') {
    closeAllFilterDropdowns();
    layout.classList.add('lg:grid-cols-12');
    leftCol.classList.add('lg:col-span-8');
    grid.classList.remove('lg:grid-cols-4', 'gap-6');
    grid.classList.add('xl:grid-cols-3', 'gap-5');
    sidebar.classList.remove('hidden');
    mobileJump.classList.remove('hidden');
    mobileJump.classList.add('inline-flex');
    refBox.classList.remove('hidden');
    refBox.classList.add('flex');
    toolbar.classList.add('hidden');
  } else {
    recommendationController?.abort();
    currentRecommendationList = [];
    layout.classList.remove('lg:grid-cols-12');
    leftCol.classList.remove('lg:col-span-8');
    grid.classList.remove('xl:grid-cols-3', 'gap-5');
    grid.classList.add('lg:grid-cols-4', 'gap-6');
    sidebar.classList.add('hidden');
    mobileJump.classList.add('hidden');
    mobileJump.classList.remove('inline-flex');
    refBox.classList.add('hidden');
    refBox.classList.remove('flex');
    toolbar.classList.remove('hidden');
  }
}

// ==================== 1. POSTER WALL ====================
function initPosterWall() {
  const columns = [
    document.getElementById('marquee-col-1'),
    document.getElementById('marquee-col-2'),
    document.getElementById('marquee-col-3'),
    document.getElementById('marquee-col-4'),
  ];

  const pool = ANIME_DATASET.length >= 16
    ? ANIME_DATASET
    : [...ANIME_DATASET, ...ANIME_DATASET, ...ANIME_DATASET];

  columns.forEach((colEl, colIdx) => {
    const slice = pool.slice(colIdx * 4, colIdx * 4 + 4);
    const loopItems = [
      ...slice.map(anime => ({ anime, isDuplicate: false })),
      ...slice.map(anime => ({ anime, isDuplicate: true })),
    ];

    colEl.innerHTML = loopItems
      .map(({ anime, isDuplicate }) => buildPosterCardHtml(anime, { isDuplicate, baseOrigin: window.location.origin }))
      .join('');

    colEl.querySelectorAll('[data-anime-id]').forEach(card => {
      card.addEventListener('click', () => {
        const anime = ANIME_DATASET.find(a => Number(a.id) === Number(card.dataset.animeId));
        if (anime) modal.show(anime);
      });
    });
    bindImageFallbacks(colEl);
  });
}

// ==================== 2. GRID RENDERING ====================
function bindCardEvents(container) {
  container.querySelectorAll('[data-anime-index]').forEach(card => {
    if (card.dataset.bound === 'true') return;
    card.dataset.bound = 'true';
    card.addEventListener('click', () => {
      const anime = currentDisplayedList[Number(card.dataset.animeIndex)];
      if (anime) modal.show(anime);
    });
  });

  container.querySelectorAll('[data-match-index]').forEach(btn => {
    if (btn.dataset.bound === 'true') return;
    btn.dataset.bound = 'true';
    btn.addEventListener('click', event => {
      event.stopPropagation();
      const anime = currentDisplayedList[Number(btn.dataset.matchIndex)];
      if (anime) {
        selectReferenceAnime(anime, { keepSearchResults: true, updateUrl: true });
      }
    });
  });

  container.querySelectorAll('a').forEach(link => {
    if (link.dataset.bound === 'true') return;
    link.dataset.bound = 'true';
    link.addEventListener('click', event => event.stopPropagation());
  });

  bindImageFallbacks(container);
}

function renderAnimeGrid(list, { showMatchAction = false, activeReferenceId = null, hidePagination = true } = {}) {
  currentDisplayedList = list;
  const grid = document.getElementById('anime-grid');

  if (hidePagination) {
    document.getElementById('pagination-controls').classList.add('hidden');
    document.getElementById('pagination-controls').classList.remove('flex');
  }

  if (!list || list.length === 0) {
    grid.innerHTML = `
      <div class="col-span-full text-center py-16 bg-slate-900/50 rounded-3xl border border-slate-800">
        <p class="text-slate-400 text-base">Tidak ada anime yang cocok ditemukan. Coba kata kunci atau kombinasi filter lain.</p>
      </div>
    `;
    announceStatus('Tidak ada anime yang cocok ditemukan.');
    return;
  }

  grid.innerHTML = list.map((anime, index) => buildAnimeCardHtml(anime, index, {
    showMatchAction,
    isActiveReference: activeReferenceId !== null && Number(anime.id) === Number(activeReferenceId),
    externalLinks: EXTERNAL_LINKS,
    baseOrigin: window.location.origin,
  })).join('');

  bindCardEvents(grid);
  announceStatus(`${list.length} anime ditampilkan.`);
}

function appendAnimeCards(newItems) {
  if (!newItems || newItems.length === 0) return;

  const grid = document.getElementById('anime-grid');
  const startIndex = currentDisplayedList.length;
  currentDisplayedList = [...currentDisplayedList, ...newItems];

  const html = newItems.map((anime, offset) => buildAnimeCardHtml(anime, startIndex + offset, {
    externalLinks: EXTERNAL_LINKS,
    baseOrigin: window.location.origin,
  })).join('');
  grid.insertAdjacentHTML('beforeend', html);
  bindCardEvents(grid);
  announceStatus(`${currentDisplayedList.length} anime ditampilkan.`);
}

// ==================== 3. RIGHT SIDEBAR RECOMMENDATIONS ====================
function renderRecommendationSidebar(list, referenceAnime, strategy = 'cosine_similarity') {
  currentRecommendationList = list;
  const listEl = document.getElementById('recommendation-list');
  const methodBadge = document.getElementById('sidebar-method-badge');
  const countBadge = document.getElementById('sidebar-count-badge');
  const subtitleEl = document.getElementById('sidebar-subtitle');
  const refTitle = referenceAnime.title || referenceAnime.name;

  document.getElementById('sidebar-title').textContent = 'Rekomendasi Match';
  countBadge.textContent = list.length > 0 ? `${list.length} judul` : '';

  if (strategy === 'cosine_similarity') {
    methodBadge.textContent = 'Cosine Similarity • TF-IDF';
    subtitleEl.textContent = `Anime lain yang paling cocok dengan "${refTitle}" berdasarkan genre, sinopsis, dan studio.`;
  } else if (strategy === 'genre_fallback') {
    methodBadge.textContent = 'Kemiripan Genre • 5.000 Dataset';
    subtitleEl.textContent = `Anime lokal dengan irisan genre paling mirip dengan "${refTitle}".`;
  } else {
    methodBadge.textContent = 'Fallback Genre Lokal';
    subtitleEl.textContent = `Menampilkan kecocokan genre sementara untuk "${refTitle}".`;
  }

  if (!list || list.length === 0) {
    listEl.innerHTML = `
      <div class="py-10 px-4 text-center rounded-2xl bg-slate-950/60 border border-slate-800/80 text-xs text-slate-400">
        Belum ada rekomendasi yang cocok untuk judul ini.
      </div>
    `;
    return;
  }

  listEl.innerHTML = list
    .map((anime, index) => buildRecommendationItemHtml(anime, index, { baseOrigin: window.location.origin }))
    .join('');

  listEl.querySelectorAll('[data-rec-index]').forEach(btn => {
    btn.addEventListener('click', () => {
      const recAnime = currentRecommendationList[Number(btn.dataset.recIndex)];
      if (recAnime) modal.show(recAnime);
    });
  });

  bindImageFallbacks(listEl);
}

function setSidebarLoading(isLoading) {
  const loadingEl = document.getElementById('sidebar-loading');
  const listEl = document.getElementById('recommendation-list');
  loadingEl.classList.toggle('hidden', !isLoading);
  listEl.classList.toggle('hidden', isLoading);
  listEl.setAttribute('aria-busy', String(isLoading));
}

async function loadRecommendationsFor(animeObj) {
  recommendationController?.abort();
  recommendationController = new AbortController();
  const requestId = ++recommendationRequestId;
  const animeTitle = animeObj.title || animeObj.name;

  document.getElementById('active-reference-name').textContent = animeTitle;
  setSidebarLoading(true);

  try {
    try {
      const res = await fetch(recommendationUrl(animeObj.id), {
        signal: recommendationController.signal,
      });
      if (requestId !== recommendationRequestId) return;

      if (res.ok) {
        const data = await res.json();
        if (requestId !== recommendationRequestId) return;

        if (Array.isArray(data.recommendations) && data.recommendations.length > 0) {
          renderRecommendationSidebar(data.recommendations, animeObj, data.strategy || 'cosine_similarity');
          return;
        }
      }
    } catch (err) {
      if (err.name === 'AbortError') return;
      console.warn('Precomputed recommendation unavailable, trying genre fallback:', err);
    }

    const genres = Array.isArray(animeObj.genres) ? animeObj.genres.filter(Boolean) : [];
    if (genres.length > 0 && API_ROUTES.recommendationsByGenres) {
      try {
        const params = new URLSearchParams({ genres: genres.join(','), limit: '12' });
        if (animeObj.id) params.set('exclude_id', String(animeObj.id));
        if (animeTitle) params.set('exclude_title', animeTitle);

        const res = await fetch(apiUrl('recommendationsByGenres', params), {
          signal: recommendationController.signal,
        });
        if (requestId !== recommendationRequestId) return;

        if (res.ok) {
          const data = await res.json();
          if (requestId !== recommendationRequestId) return;

          if (Array.isArray(data.recommendations) && data.recommendations.length > 0) {
            renderRecommendationSidebar(data.recommendations, animeObj, data.strategy || 'genre_fallback');
            return;
          }
        }
      } catch (err) {
        if (err.name === 'AbortError') return;
        console.warn('Backend genre fallback unavailable, using client-side fallback:', err);
      }
    }

    if (requestId !== recommendationRequestId) return;

    const clientFallback = ANIME_DATASET
      .filter(item => Number(item.id) !== Number(animeObj.id))
      .map(item => {
        const sharedGenres = (item.genres || []).filter(g => genres.includes(g)).length;
        const unionGenres = new Set([...genres, ...(item.genres || [])]).size;
        const genreScore = unionGenres > 0 ? sharedGenres / unionGenres : 0;

        return { ...item, genreMatchScore: Math.round(genreScore * 100) };
      })
      .sort((a, b) => b.genreMatchScore - a.genreMatchScore || (Number(b.score) || 0) - (Number(a.score) || 0))
      .slice(0, 12);

    renderRecommendationSidebar(clientFallback, animeObj, 'client_fallback');
  } finally {
    if (requestId === recommendationRequestId) {
      setSidebarLoading(false);
    }
  }
}

async function selectReferenceAnime(
  animeObj,
  {
    keepSearchResults = false,
    resultsList = null,
    queryLabel = null,
    sourceLabel = null,
    shouldScroll = true,
    updateUrl = true,
    pushHistory = false,
  } = {},
) {
  hideErrorBanner();
  clearGenrePills();
  setWorkspaceMode('split');

  const animeTitle = animeObj.title || animeObj.name;

  if (keepSearchResults && currentDisplayedList.length > 0) {
    renderAnimeGrid(currentDisplayedList, {
      showMatchAction: true,
      activeReferenceId: animeObj.id,
      hidePagination: true,
    });
    document.getElementById('section-subtitle').textContent = `Panel kanan sekarang menampilkan anime lain yang paling mirip dengan "${animeTitle}".`;
  } else {
    const leftItems = Array.isArray(resultsList) && resultsList.length > 0 ? resultsList : [animeObj];
    const isMultiResult = leftItems.length > 1;
    const kickerText = sourceLabel
      || (animeObj.dataSource === 'jikan' ? 'Hasil Pencarian • Jikan API v4' : 'Hasil Pencarian & Rekomendasi Match');

    currentSearchQuery = queryLabel || '';
    document.getElementById('section-kicker').textContent = kickerText;
    document.getElementById('section-title').textContent = queryLabel
      ? `Hasil Pencarian "${queryLabel}"`
      : animeTitle;
    document.getElementById('section-subtitle').textContent = isMultiResult
      ? `Ditemukan ${leftItems.length} judul terkait. Klik tombol Match pada kartu mana saja untuk mengubah rekomendasi di panel kanan.`
      : 'Menampilkan anime acuan di kiri dan daftar anime lain yang paling cocok di panel kanan.';

    renderAnimeGrid(leftItems, {
      showMatchAction: true,
      activeReferenceId: animeObj.id,
      hidePagination: true,
    });
  }

  if (updateUrl) {
    if (currentSearchQuery) {
      syncBrowserUrl({ mode: 'search', query: currentSearchQuery, refId: animeObj.id }, { push: pushHistory });
    } else if (animeObj.id) {
      syncBrowserUrl({ mode: 'anime', animeId: animeObj.id }, { push: pushHistory });
    }
  }

  if (shouldScroll) {
    scrollToResults();
  }

  await loadRecommendationsFor(animeObj);
}

async function openAnimeByIdFromUrl(animeId) {
  hideErrorBanner();
  const loadingBanner = document.getElementById('loading-banner');
  document.getElementById('loading-text').textContent = 'Memuat anime dan rekomendasinya...';
  loadingBanner.classList.remove('hidden');

  try {
    const res = await fetch(recommendationUrl(animeId));
    if (!res.ok) throw new Error(`Anime lookup returned HTTP ${res.status}`);

    const data = await res.json();

    if (data.source) {
      searchInput.value = data.source.title || data.source.name || '';
      currentSearchQuery = '';
      clearGenrePills();
      setWorkspaceMode('split');
      document.getElementById('section-kicker').textContent = 'Hasil Pencarian & Rekomendasi Match';
      document.getElementById('section-title').textContent = data.source.title || data.source.name;
      document.getElementById('section-subtitle').textContent = 'Menampilkan anime acuan di kiri dan daftar anime lain yang paling cocok di panel kanan.';
      document.getElementById('active-reference-name').textContent = data.source.title || data.source.name;

      renderAnimeGrid([data.source], {
        showMatchAction: true,
        activeReferenceId: data.source.id,
        hidePagination: true,
      });
      renderRecommendationSidebar(data.recommendations || [], data.source, data.strategy || 'cosine_similarity');
      return;
    }

    await applyBrowseFilters({ genre: 'All', type: 'All', sort: 'score', shouldScroll: false, updateUrl: true });
  } catch (error) {
    console.warn('Failed to restore anime from URL:', error);
    showErrorBanner('Anime dari tautan tidak ditemukan di dataset lokal. Menampilkan katalog utama.');
    await applyBrowseFilters({ genre: 'All', type: 'All', sort: 'score', shouldScroll: false, updateUrl: true });
  } finally {
    loadingBanner.classList.add('hidden');
  }
}

// ==================== 4. SEARCH & AUTOCOMPLETE ====================
let searchTimeout = null;
let autocompleteResults = [];
let autocompleteRequestId = 0;
let autocompleteController = null;
let activeAutocompleteIndex = -1;

function setAutocompleteOpen(isOpen) {
  dropdown.classList.toggle('hidden', !isOpen);
  searchInput.setAttribute('aria-expanded', String(isOpen));

  if (!isOpen) {
    activeAutocompleteIndex = -1;
    searchInput.removeAttribute('aria-activedescendant');
  }
}

function setActiveAutocompleteOption(index) {
  const options = [...dropdown.querySelectorAll('[role="option"]')];
  if (options.length === 0) return;

  activeAutocompleteIndex = (index + options.length) % options.length;
  options.forEach((option, optionIndex) => {
    const isActive = optionIndex === activeAutocompleteIndex;
    option.setAttribute('aria-selected', String(isActive));
    option.classList.toggle('bg-slate-800/90', isActive);
  });

  const activeOption = options[activeAutocompleteIndex];
  searchInput.setAttribute('aria-activedescendant', activeOption.id);
  activeOption.scrollIntoView({ block: 'nearest' });
}

searchInput.addEventListener('input', e => {
  const query = e.target.value.trim();
  clearTimeout(searchTimeout);
  autocompleteController?.abort();
  const requestId = ++autocompleteRequestId;

  if (!query) {
    autocompleteResults = [];
    setAutocompleteOpen(false);
    return;
  }

  searchTimeout = setTimeout(async () => {
    autocompleteController = new AbortController();

    try {
      const res = await fetch(apiUrl('search', { q: query }), {
        signal: autocompleteController.signal,
      });
      if (requestId !== autocompleteRequestId) return;

      if (res.ok) {
        const matches = await res.json();
        if (requestId !== autocompleteRequestId) return;

        if (matches.length > 0) {
          autocompleteResults = matches;
          dropdown.innerHTML = matches.map((anime, index) => {
            const title = anime.title || anime.name;
            const fallback = createFallbackCover(title);
            const imageUrl = safeHttpUrl(anime.image, fallback);
            const genresText = (anime.genres || []).join(', ');
            return `
              <button id="autocomplete-option-${index}" type="button" role="option" aria-selected="false" data-autocomplete-index="${index}" class="flex w-full items-center gap-3.5 p-3 text-left hover:bg-slate-800/90 cursor-pointer transition-colors">
                <img
                  src="${escapeHtml(imageUrl)}"
                  alt="${escapeHtml(title)}"
                  data-fallback-src="${escapeHtml(fallback)}"
                  class="w-10 h-14 object-cover rounded-lg shrink-0 bg-slate-950"
                />
                <div class="min-w-0 flex-1">
                  <p class="text-sm font-bold text-white truncate">${escapeHtml(title)}</p>
                  <p class="text-xs text-slate-400 truncate">${escapeHtml(anime.year || '')} • ${escapeHtml(genresText)}</p>
                </div>
                <span class="inline-flex items-center gap-1 text-xs font-bold text-amber-300 shrink-0">${ICONS.star}<span>${escapeHtml(formatScore(anime.score))}</span></span>
              </button>
            `;
          }).join('');

          dropdown.querySelectorAll('[data-autocomplete-index]').forEach(option => {
            option.addEventListener('click', () => {
              selectAnimeObject(autocompleteResults[Number(option.dataset.autocompleteIndex)]);
            });
          });
          bindImageFallbacks(dropdown);
          setAutocompleteOpen(true);
          announceStatus(`${matches.length} saran anime ditemukan.`);
          return;
        }
      }
    } catch (err) {
      if (err.name === 'AbortError') return;
      console.warn('Local search error:', err);
    }

    if (requestId !== autocompleteRequestId) return;

    autocompleteResults = [];
    dropdown.innerHTML = `
      <button id="autocomplete-option-external" type="button" role="option" aria-selected="false" data-jikan-search class="w-full p-3.5 hover:bg-slate-800/90 cursor-pointer text-left text-xs text-cyan-300 flex items-center justify-between">
        <span>Cari "<strong>${escapeHtml(query)}</strong>" langsung via Jikan API (MyAnimeList)</span>
        <span aria-hidden="true">Enter</span>
      </button>
    `;
    dropdown.querySelector('[data-jikan-search]').addEventListener('click', () => {
      handleSearchSubmit({ skipLocal: true });
    });
    setAutocompleteOpen(true);
    announceStatus('Tidak ditemukan di data lokal. Pencarian eksternal tersedia.');
  }, 250);
});

searchInput.addEventListener('keydown', e => {
  const options = [...dropdown.querySelectorAll('[role="option"]')];

  if (e.key === 'ArrowDown' && options.length > 0) {
    e.preventDefault();
    setAutocompleteOpen(true);
    setActiveAutocompleteOption(activeAutocompleteIndex + 1);
    return;
  }

  if (e.key === 'ArrowUp' && options.length > 0) {
    e.preventDefault();
    setAutocompleteOpen(true);
    setActiveAutocompleteOption(activeAutocompleteIndex - 1);
    return;
  }

  if (e.key === 'Escape') {
    setAutocompleteOpen(false);
    return;
  }

  if (e.key === 'Enter') {
    e.preventDefault();

    if (activeAutocompleteIndex >= 0 && options[activeAutocompleteIndex]) {
      options[activeAutocompleteIndex].click();
      return;
    }

    setAutocompleteOpen(false);
    handleSearchSubmit();
  }
});

document.addEventListener('click', e => {
  if (!document.getElementById('search-container').contains(e.target)) {
    setAutocompleteOpen(false);
  }
});

function selectAnimeObject(anime) {
  const queryBeforeSelect = searchInput.value.trim();
  const title = anime.title || anime.name;
  searchInput.value = title;
  autocompleteController?.abort();
  setAutocompleteOpen(false);

  const groupedResults = autocompleteResults.length > 1 ? autocompleteResults : [anime];
  selectReferenceAnime(anime, {
    resultsList: groupedResults,
    queryLabel: groupedResults.length > 1 ? queryBeforeSelect || title : null,
    sourceLabel: 'Hasil Pencarian • Dataset Lokal',
    updateUrl: true,
    pushHistory: true,
  });
}

function setSearchPending(isPending) {
  searchSubmitButton.disabled = isPending;
  searchSubmitButton.setAttribute('aria-busy', String(isPending));
  searchSubmitButton.textContent = isPending ? 'Mencari…' : 'Cari Anime';
  document.getElementById('anime-grid').setAttribute('aria-busy', String(isPending));
}

async function handleSearchSubmit({
  skipLocal = false,
  preferredRefId = null,
  shouldScroll = true,
  updateUrl = true,
  pushHistory = true,
} = {}) {
  const query = searchInput.value.trim();
  autocompleteController?.abort();
  setAutocompleteOpen(false);
  if (!query || searchSubmitButton.disabled) return;

  hideErrorBanner();
  const loadingBanner = document.getElementById('loading-banner');
  const loadingText = document.getElementById('loading-text');
  setSearchPending(true);
  loadingBanner.classList.remove('hidden');
  loadingText.textContent = skipLocal
    ? `Mengambil data "${query}" dari Jikan API (MyAnimeList)...`
    : `Mencari "${query}" di dataset lokal & Jikan API...`;
  if (shouldScroll) scrollToResults();

  try {
    if (!skipLocal) {
      try {
        const localRes = await fetch(apiUrl('search', { q: query, limit: '24' }));
        if (localRes.ok) {
          const localData = await localRes.json();
          if (localData.length > 0) {
            const initialRef = preferredRefId !== null
              ? (localData.find(item => Number(item.id) === Number(preferredRefId)) || localData[0])
              : localData[0];

            await selectReferenceAnime(initialRef, {
              resultsList: localData,
              queryLabel: query,
              sourceLabel: 'Hasil Pencarian • Dataset Lokal',
              shouldScroll: false,
              updateUrl,
              pushHistory,
            });
            return;
          }
        }
      } catch (err) {
        console.warn('Search local fallback:', err);
      }
    }

    try {
      loadingText.textContent = `Mengambil data visual & anime terbaru untuk "${query}" dari Jikan API...`;
      const res = await fetch(apiUrl('externalSearch', { q: query }));
      const payload = await res.json();

      if (!res.ok) {
        throw new Error(payload.message || `External search returned HTTP ${res.status}`);
      }

      const apiData = payload.data || [];

      if (apiData.length > 0) {
        const initialRef = preferredRefId !== null
          ? (apiData.find(item => Number(item.id) === Number(preferredRefId)) || apiData[0])
          : apiData[0];

        await selectReferenceAnime(initialRef, {
          resultsList: apiData,
          queryLabel: query,
          sourceLabel: 'Live Fetch • Jikan API v4',
          shouldScroll: false,
          updateUrl,
          pushHistory,
        });
      } else {
        currentSearchQuery = query;
        setWorkspaceMode('browse');
        clearGenrePills();
        document.getElementById('section-kicker').textContent = 'Hasil Pencarian';
        document.getElementById('section-title').textContent = `Tidak ditemukan hasil untuk "${query}"`;
        document.getElementById('section-subtitle').textContent = 'Tidak ditemukan anime yang cocok di dataset lokal maupun katalog Jikan API.';
        renderAnimeGrid([]);
        if (updateUrl) syncBrowserUrl({ mode: 'search', query }, { push: pushHistory });
      }
    } catch (err) {
      setWorkspaceMode('browse');
      clearGenrePills();
      document.getElementById('section-kicker').textContent = 'Layanan Eksternal Tidak Tersedia';
      document.getElementById('section-title').textContent = `Pencarian "${query}" belum dapat diselesaikan`;
      document.getElementById('section-subtitle').textContent = 'Jikan API sedang tidak dapat dihubungi. Silakan coba kembali beberapa saat lagi.';
      renderAnimeGrid([]);
      showErrorBanner('Jikan API sedang tidak dapat dihubungi. Silakan coba kembali beberapa saat lagi.');
      console.error('External anime search error:', err);
    }
  } finally {
    setSearchPending(false);
    loadingBanner.classList.add('hidden');
  }
}

// ==================== 5. BROWSE FILTERS, PAGINATION & RESET ====================
function updatePaginationControls(meta) {
  browseState.page = meta.current_page;
  browseState.lastPage = meta.last_page;
  browseState.total = meta.total;

  const controls = document.getElementById('pagination-controls');
  const button = document.getElementById('load-more-btn');
  document.getElementById('pagination-status').textContent = `${currentDisplayedList.length} dari ${meta.total} anime`;

  controls.classList.remove('hidden');
  controls.classList.add('flex');
  button.classList.toggle('hidden', meta.current_page >= meta.last_page);
  button.disabled = browseState.isLoading;
}

async function loadBrowsePage(reset = false) {
  if (browseState.isLoading && !reset) return;

  hideErrorBanner();
  browseState.isLoading = true;
  const requestId = ++browseState.requestId;
  const loadingBanner = document.getElementById('loading-banner');
  const loadMoreButton = document.getElementById('load-more-btn');
  const animeGrid = document.getElementById('anime-grid');
  const targetPage = reset ? 1 : browseState.page + 1;
  const params = new URLSearchParams({
    page: String(targetPage),
    per_page: '16',
    sort: browseState.sort,
  });

  if (browseState.genre !== 'All') params.set('genre', browseState.genre);
  if (browseState.type !== 'All') params.set('type', browseState.type);

  document.getElementById('loading-text').textContent = 'Memuat katalog anime dari dataset lokal...';
  if (reset) loadingBanner.classList.remove('hidden');
  loadMoreButton.disabled = true;
  loadMoreButton.textContent = 'Memuat…';
  animeGrid.setAttribute('aria-busy', 'true');

  try {
    const response = await fetch(apiUrl('browse', params));
    if (!response.ok) throw new Error(`Local dataset returned HTTP ${response.status}`);

    const payload = await response.json();
    if (requestId !== browseState.requestId) return;

    if (reset) {
      renderAnimeGrid(payload.data, { hidePagination: false });
    } else {
      appendAnimeCards(payload.data);
    }

    updatePaginationControls(payload.meta);
  } catch (error) {
    if (requestId !== browseState.requestId) return;

    console.error('Browse local dataset error:', error);

    if (reset) {
      const fallbackList = [...ANIME_DATASET]
        .filter(anime => (browseState.genre === 'All'
          || (anime.genres || []).some(item => item.toLowerCase() === browseState.genre.toLowerCase()))
          && (browseState.type === 'All'
            || String(anime.type || '').toLowerCase() === browseState.type.toLowerCase()))
        .sort((left, right) => (Number(right.score) || 0) - (Number(left.score) || 0))
        .slice(0, 16);
      renderAnimeGrid(fallbackList);
    } else {
      showErrorBanner('Gagal memuat halaman berikutnya. Silakan klik "Muat Lebih Banyak" lagi.');
    }
  } finally {
    if (requestId !== browseState.requestId) return;

    browseState.isLoading = false;
    loadingBanner.classList.add('hidden');
    loadMoreButton.disabled = false;
    loadMoreButton.textContent = 'Muat Lebih Banyak';
    animeGrid.setAttribute('aria-busy', 'false');
  }
}

async function applyBrowseFilters({
  genre = browseState.genre,
  type = browseState.type,
  sort = browseState.sort,
  shouldScroll = false,
  updateUrl = true,
  pushHistory = false,
} = {}) {
  currentSearchQuery = '';
  browseState.genre = genre;
  browseState.type = type;
  browseState.sort = sort;
  browseState.page = 1;

  setWorkspaceMode('browse');
  setGenrePillActive(genre);
  syncToolbarControls();
  updateBrowseHeading();

  if (updateUrl) {
    syncBrowserUrl({ mode: 'browse', genre, type, sort }, { push: pushHistory });
  }

  await loadBrowsePage(true);

  if (shouldScroll) scrollToResults();
}

function resetToDefault() {
  searchInput.value = '';
  autocompleteResults = [];
  setAutocompleteOpen(false);
  applyBrowseFilters({
    genre: 'All',
    type: 'All',
    sort: 'score',
    shouldScroll: true,
    updateUrl: true,
    pushHistory: true,
  });
}

async function pickRandomAnime() {
  const randomButton = document.getElementById('random-anime-btn');
  if (randomButton.disabled) return;

  randomButton.disabled = true;
  randomButton.setAttribute('aria-busy', 'true');

  try {
    const response = await fetch(apiUrl('random'));
    if (!response.ok) throw new Error(`Random anime returned HTTP ${response.status}`);

    const randomAnime = await response.json();
    searchInput.value = randomAnime.title || randomAnime.name;
    await selectReferenceAnime(randomAnime, {
      resultsList: [randomAnime],
      sourceLabel: 'Anime Acak • Rekomendasi Match',
      updateUrl: true,
      pushHistory: true,
    });
  } catch (error) {
    console.error('Random anime error:', error);
    const fallbackAnime = ANIME_DATASET[Math.floor(Math.random() * ANIME_DATASET.length)];
    searchInput.value = fallbackAnime.title || fallbackAnime.name;
    await selectReferenceAnime(fallbackAnime, {
      resultsList: [fallbackAnime],
      sourceLabel: 'Anime Acak • Rekomendasi Match',
      updateUrl: true,
      pushHistory: true,
    });
  } finally {
    randomButton.disabled = false;
    randomButton.setAttribute('aria-busy', 'false');
  }
}

// ==================== 6. INITIALIZATION & HISTORY ====================
async function restoreFromLocation({ isInitialLoad = false } = {}) {
  const urlState = parseUrlState(window.location.search);

  if (urlState.mode === 'search') {
    searchInput.value = urlState.query;
    await handleSearchSubmit({
      preferredRefId: urlState.refId,
      shouldScroll: !isInitialLoad,
      updateUrl: false,
    });
    return;
  }

  if (urlState.mode === 'anime') {
    await openAnimeByIdFromUrl(urlState.animeId);
    return;
  }

  const isDefaultBrowse = urlState.genre === 'All'
    && urlState.type === 'All'
    && urlState.sort === 'score';

  searchInput.value = '';
  if (isInitialLoad && isDefaultBrowse && INITIAL_BROWSE && INITIAL_BROWSE.data.length > 0) {
    browseState.genre = 'All';
    browseState.type = 'All';
    browseState.sort = 'score';
    setWorkspaceMode('browse');
    setGenrePillActive('All');
    syncToolbarControls();
    updateBrowseHeading();
    renderAnimeGrid(INITIAL_BROWSE.data, { hidePagination: false });
    if (INITIAL_BROWSE.meta) updatePaginationControls(INITIAL_BROWSE.meta);
    return;
  }

  await applyBrowseFilters({
    genre: urlState.genre,
    type: urlState.type,
    sort: urlState.sort,
    shouldScroll: false,
    updateUrl: false,
  });
}

window.addEventListener('popstate', () => {
  modal.close({ restoreFocus: false });
  restoreFromLocation({ isInitialLoad: false });
});

window.addEventListener('DOMContentLoaded', () => {
  document.getElementById('reset-home-link').addEventListener('click', event => {
    event.preventDefault();
    resetToDefault();
  });
  document.getElementById('random-anime-btn').addEventListener('click', pickRandomAnime);
  document.getElementById('search-submit-btn').addEventListener('click', () => handleSearchSubmit());
  document.getElementById('reset-filter-btn').addEventListener('click', resetToDefault);
  document.getElementById('toolbar-reset-btn').addEventListener('click', resetToDefault);
  document.getElementById('error-dismiss-btn').addEventListener('click', hideErrorBanner);

  document.querySelectorAll('.genre-pill').forEach(button => {
    button.addEventListener('click', () => {
      searchInput.value = '';
      applyBrowseFilters({
        genre: button.dataset.genre,
        shouldScroll: true,
        updateUrl: true,
        pushHistory: true,
      });
    });
  });

  initFilterDropdowns({
    onSelect: (name, value) => {
      applyBrowseFilters({
        [name]: value,
        shouldScroll: false,
        updateUrl: true,
        pushHistory: true,
      });
    },
  });

  modal.bindGlobalHandlers();
  document.getElementById('load-more-btn').addEventListener('click', () => loadBrowsePage());

  initPosterWall();
  restoreFromLocation({ isInitialLoad: true });
});
