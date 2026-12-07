import { apiUrl as buildApiUrl } from './animatch/api-routes.js';
import { createFallbackCover, escapeHtml, formatScore, safeHttpUrl } from './animatch/formatters.js';
import { ICONS } from './animatch/icons.js';

const bootstrapEl = document.getElementById('datamining-bootstrap');

if (!(bootstrapEl instanceof HTMLScriptElement)) {
  throw new Error('Data Mining bootstrap data is missing.');
}

const bootstrap = JSON.parse(bootstrapEl.textContent || '{}');
const BENCHMARK = bootstrap.benchmark || {};
const ALGORITHMS = Array.isArray(BENCHMARK.algorithms) ? BENCHMARK.algorithms : [];
const ROUTES = Object.freeze(bootstrap.routes || {});

const ALGO_COLORS = {
  tfidf_cosine: { hex: '#8B5CF6', badge: 'bg-violet-500/15 text-violet-300 border-violet-500/35', ring: 'border-violet-500/50' },
  knn_euclidean: { hex: '#06B6D4', badge: 'bg-cyan-500/15 text-cyan-300 border-cyan-500/35', ring: 'border-cyan-500/40' },
  lsa_svd: { hex: '#10B981', badge: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/35', ring: 'border-emerald-500/40' },
  jaccard_genre: { hex: '#F59E0B', badge: 'bg-amber-500/15 text-amber-300 border-amber-500/35', ring: 'border-amber-500/40' },
};

const METRIC_DEFINITIONS = [
  {
    key: 'same_franchise_rate',
    label: 'Franchise Redundancy',
    unit: '%',
    higherIsBetter: false,
    max: 20,
    insight: 'Mengukur persentase rekomendasi yang sebenarnya hanya sekuel/OVA/movie dari anime yang sama. Nilai 0% pada TF-IDF + Cosine (AniMatch) membuktikan efektivitas deduplikasi franchise dibandingkan KNN (13,54%) dan LSA (12,14%).',
  },
  {
    key: 'avg_score_quality',
    label: 'Rata-rata Rating MAL',
    unit: '',
    higherIsBetter: true,
    max: 10,
    insight: 'Mengukur kualitas rata-rata skor MAL dari anime yang direkomendasikan. TF-IDF + Cosine mencapai rating tertinggi berkat quality-aware re-ranking tanpa mengorbankan relevansi konten.',
  },
  {
    key: 'avg_genre_precision',
    label: 'Genre Relevance@12',
    unit: '%',
    higherIsBetter: true,
    max: 100,
    insight: 'Rata-rata Jaccard overlap genre antara anime acuan dan 12 rekomendasinya. Jaccard Genre unggul secara mekanis karena mengoptimalkan genre saja, sementara model TF-IDF/LSA menyeimbangkannya dengan sinopsis dan studio.',
  },
  {
    key: 'avg_synopsis_coherence',
    label: 'Synopsis Coherence@12',
    unit: '%',
    higherIsBetter: true,
    max: 10,
    insight: 'Mengukur kesamaan semantik teks sinopsis antar rekomendasi. KNN Euclidean & LSA unggul karena tidak membuang sekuel (yang sinopsisnya berbagi nama tokoh), sedangkan Jaccard Genre paling rendah karena mengabaikan sinopsis.',
  },
  {
    key: 'catalog_coverage',
    label: 'Catalog Coverage',
    unit: '%',
    higherIsBetter: true,
    max: 100,
    insight: 'Persentase dari 5.000 anime unik yang pernah muncul sebagai rekomendasi. Jaccard Genre hanya menjangkau 69% katalog karena terlalu sering memunculkan anime populer yang sama, sedangkan KNN & LSA menjangkau >95%.',
  },
  {
    key: 'intra_list_diversity',
    label: 'Intra-List Diversity',
    unit: '%',
    higherIsBetter: true,
    max: 50,
    insight: 'Mengukur keberagaman antar 12 item rekomendasi (1 - rata-rata kemiripan berpasangan). Nilai lebih tinggi berarti daftar rekomendasi tidak monoton.',
  },
  {
    key: 'compute_time_seconds',
    label: 'Waktu Komputasi',
    unit: 's',
    higherIsBetter: false,
    max: 6,
    insight: 'Durasi pelatihan vektorisasi dan inferensi seluruh 5.000 anime. Jaccard paling cepat karena hanya 18 dimensi biner; TF-IDF + Cosine memakan waktu lebih lama karena tahap deduplikasi franchise & re-ranking.',
  },
];

let activeMetricKey = METRIC_DEFINITIONS[0].key;
let compareController = null;
let compareRequestId = 0;

function compareUrl(animeId) {
  return buildApiUrl(ROUTES, 'compare', {}, window.location.origin)
    .replace('__ANIME_ID__', encodeURIComponent(String(animeId)));
}

function searchUrl(query) {
  return buildApiUrl(ROUTES, 'search', { q: query, limit: '8' }, window.location.origin);
}

function svgProgressBar(percent, colorHex) {
  const clamped = Math.max(2, Math.min(100, Number.isFinite(percent) ? percent : 0));

  return `
    <svg aria-hidden="true" viewBox="0 0 100 6" preserveAspectRatio="none" class="w-full h-2.5 rounded-full overflow-hidden block">
      <rect x="0" y="0" width="100" height="6" rx="3" fill="#1E293B"></rect>
      <rect x="0" y="0" width="${clamped.toFixed(1)}" height="6" rx="3" fill="${colorHex}"></rect>
    </svg>
  `;
}

function bindImageFallbacks(container) {
  container.querySelectorAll('img[data-fallback-src]').forEach(image => {
    const applyFallback = () => {
      image.src = image.dataset.fallbackSrc;
      image.removeAttribute('data-fallback-src');
    };
    image.addEventListener('error', applyFallback, { once: true });
    if (image.complete && image.naturalWidth === 0) applyFallback();
  });
}

// ==================== 1. METRIC TABS & SVG BAR CHART ====================
function findBestValue(metricKey, higherIsBetter) {
  const values = ALGORITHMS.map(a => Number(a.metrics?.[metricKey] ?? 0));
  if (values.length === 0) return 0;

  return higherIsBetter ? Math.max(...values) : Math.min(...values);
}

function renderMetricTabs() {
  const container = document.getElementById('metric-tabs');
  container.innerHTML = METRIC_DEFINITIONS.map(def => {
    const isActive = def.key === activeMetricKey;

    return `
      <button
        type="button"
        role="tab"
        aria-selected="${String(isActive)}"
        data-metric-tab="${escapeHtml(def.key)}"
        class="px-3.5 py-2 rounded-xl text-xs font-semibold transition-all border ${isActive
          ? 'bg-[#8B5CF6] text-white border-violet-400/60 shadow-md shadow-violet-500/25'
          : 'bg-slate-950/70 text-slate-300 border-slate-800 hover:bg-slate-800 hover:text-white'}"
      >
        ${escapeHtml(def.label)}
      </button>
    `;
  }).join('');

  container.querySelectorAll('[data-metric-tab]').forEach(btn => {
    btn.addEventListener('click', () => {
      activeMetricKey = btn.dataset.metricTab;
      renderMetricTabs();
      renderMetricChart();
    });
  });
}

function renderMetricChart() {
  const def = METRIC_DEFINITIONS.find(item => item.key === activeMetricKey) || METRIC_DEFINITIONS[0];
  const bestVal = findBestValue(def.key, def.higherIsBetter);
  const maxVal = Math.max(def.max, ...ALGORITHMS.map(a => Number(a.metrics?.[def.key] ?? 0)), 1);

  const chartEl = document.getElementById('metric-chart-container');
  let winnerName = '';

  chartEl.innerHTML = ALGORITHMS.map(algo => {
    const value = Number(algo.metrics?.[def.key] ?? 0);
    const isWinner = value === bestVal;
    if (isWinner) winnerName = `${algo.name} (${value}${def.unit})`;

    const widthPct = def.key === 'same_franchise_rate' && value === 0
      ? 2
      : (value / maxVal) * 100;
    const color = (ALGO_COLORS[algo.key] || ALGO_COLORS.tfidf_cosine).hex;

    return `
      <div class="space-y-1.5">
        <div class="flex items-center justify-between gap-3 text-xs sm:text-sm">
          <div class="flex items-center gap-2 min-w-0">
            <span class="font-bold text-white truncate">${escapeHtml(algo.name)}</span>
            ${isWinner
              ? '<span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30 shrink-0">Terbaik</span>'
              : ''}
          </div>
          <span class="font-mono font-bold ${isWinner ? 'text-emerald-300' : 'text-slate-200'} shrink-0">
            ${escapeHtml(value)}${escapeHtml(def.unit)}
          </span>
        </div>
        ${svgProgressBar(widthPct, color)}
      </div>
    `;
  }).join('');

  document.getElementById('metric-insight-title').textContent = `${def.label} (${def.higherIsBetter ? 'Lebih tinggi lebih baik' : 'Lebih rendah lebih baik'})`;
  document.getElementById('metric-insight-desc').textContent = def.insight;
  document.getElementById('metric-insight-winner').textContent = winnerName;
}

function renderMetricsTable() {
  const tbody = document.getElementById('metrics-table-body');
  const best = {
    avg_genre_precision: findBestValue('avg_genre_precision', true),
    avg_synopsis_coherence: findBestValue('avg_synopsis_coherence', true),
    catalog_coverage: findBestValue('catalog_coverage', true),
    intra_list_diversity: findBestValue('intra_list_diversity', true),
    avg_score_quality: findBestValue('avg_score_quality', true),
    same_franchise_rate: findBestValue('same_franchise_rate', false),
    compute_time_seconds: findBestValue('compute_time_seconds', false),
  };

  const cellClass = (val, bestVal) => (Number(val) === Number(bestVal)
    ? 'font-bold text-emerald-300'
    : 'text-slate-200');

  tbody.innerHTML = ALGORITHMS.map(algo => {
    const m = algo.metrics || {};
    const palette = ALGO_COLORS[algo.key] || ALGO_COLORS.tfidf_cosine;

    return `
      <tr class="hover:bg-slate-800/40 transition-colors">
        <td class="py-3.5 px-5">
          <div class="font-bold text-white">${escapeHtml(algo.name)}</div>
          <span class="inline-block mt-1 px-2 py-0.5 rounded-md text-[10px] font-semibold border ${palette.badge}">${escapeHtml(algo.role)}</span>
        </td>
        <td class="py-3.5 px-4 text-right font-mono ${cellClass(m.avg_genre_precision, best.avg_genre_precision)}">${m.avg_genre_precision}%</td>
        <td class="py-3.5 px-4 text-right font-mono ${cellClass(m.avg_synopsis_coherence, best.avg_synopsis_coherence)}">${m.avg_synopsis_coherence}%</td>
        <td class="py-3.5 px-4 text-right font-mono ${cellClass(m.catalog_coverage, best.catalog_coverage)}">${m.catalog_coverage}%</td>
        <td class="py-3.5 px-4 text-right font-mono ${cellClass(m.intra_list_diversity, best.intra_list_diversity)}">${m.intra_list_diversity}%</td>
        <td class="py-3.5 px-4 text-right font-mono ${cellClass(m.avg_score_quality, best.avg_score_quality)}">${Number(m.avg_score_quality).toFixed(2)}</td>
        <td class="py-3.5 px-4 text-right font-mono ${cellClass(m.same_franchise_rate, best.same_franchise_rate)}">${m.same_franchise_rate}%</td>
        <td class="py-3.5 px-4 text-right font-mono text-slate-300">${Number(m.feature_dimensions || 0).toLocaleString('id-ID')}</td>
        <td class="py-3.5 px-5 text-right font-mono ${cellClass(m.compute_time_seconds, best.compute_time_seconds)}">${m.compute_time_seconds}s</td>
      </tr>
    `;
  }).join('');
}

// ==================== 2. EXPLORATORY DATA ANALYSIS (EDA) ====================
function renderEdaCharts() {
  const eda = BENCHMARK.eda || {};

  const genres = eda.top_genres || [];
  const maxGenre = Math.max(...genres.map(g => g.count), 1);
  document.getElementById('eda-genres-chart').innerHTML = genres.map(item => `
    <div class="space-y-1">
      <div class="flex justify-between text-xs">
        <span class="text-slate-200 font-medium">${escapeHtml(item.name)}</span>
        <span class="font-mono text-slate-400">${item.count.toLocaleString('id-ID')}</span>
      </div>
      ${svgProgressBar((item.count / maxGenre) * 100, '#8B5CF6')}
    </div>
  `).join('');

  const scores = eda.score_distribution || [];
  const maxScore = Math.max(...scores.map(s => s.count), 1);
  document.getElementById('eda-scores-chart').innerHTML = scores.map(item => `
    <div class="space-y-1">
      <div class="flex justify-between text-xs">
        <span class="text-slate-200 font-medium">${escapeHtml(item.bucket)}</span>
        <span class="font-mono text-slate-400">${item.count.toLocaleString('id-ID')} anime</span>
      </div>
      ${svgProgressBar((item.count / maxScore) * 100, '#06B6D4')}
    </div>
  `).join('');

  const types = eda.type_distribution || [];
  const maxType = Math.max(...types.map(t => t.count), 1);
  document.getElementById('eda-types-chart').innerHTML = types.map(item => `
    <div class="space-y-1">
      <div class="flex justify-between text-xs">
        <span class="text-slate-200 font-medium">${escapeHtml(item.name)}</span>
        <span class="font-mono text-slate-400">${item.count.toLocaleString('id-ID')}</span>
      </div>
      ${svgProgressBar((item.count / maxType) * 100, '#10B981')}
    </div>
  `).join('');

  const eras = eda.era_distribution || [];
  const maxEra = Math.max(...eras.map(e => e.count), 1);
  document.getElementById('eda-era-chart').innerHTML = eras.map(item => `
    <div class="space-y-1">
      <div class="flex justify-between text-xs">
        <span class="text-slate-200 font-medium">${escapeHtml(item.era)}</span>
        <span class="font-mono text-slate-400">${item.count.toLocaleString('id-ID')}</span>
      </div>
      ${svgProgressBar((item.count / maxEra) * 100, '#F59E0B')}
    </div>
  `).join('');
}

// ==================== 3. INTERACTIVE 4-ALGORITHM COMPARATOR ====================
function highlightPresetButton(activeId) {
  document.querySelectorAll('.dm-preset-btn').forEach(btn => {
    const isActive = Number(btn.dataset.presetId) === Number(activeId);
    btn.classList.toggle('bg-[#8B5CF6]', isActive);
    btn.classList.toggle('text-white', isActive);
    btn.classList.toggle('border-violet-400/60', isActive);
    btn.classList.toggle('bg-slate-900', !isActive);
    btn.classList.toggle('text-slate-300', !isActive);
    btn.classList.toggle('border-slate-700/80', !isActive);
  });
}

function renderComparison(data) {
  if (!data || !data.source) return;

  const source = data.source;
  const title = source.title || source.name;
  const fallback = createFallbackCover(title);
  const imageUrl = safeHttpUrl(source.image, fallback, window.location.origin);
  const genresHtml = (source.genres || []).map(g =>
    `<span class="px-2.5 py-0.5 rounded-lg text-[11px] font-medium bg-violet-500/15 text-violet-300 border border-violet-500/30">${escapeHtml(g)}</span>`,
  ).join('');

  const consensusList = Array.isArray(data.consensus) ? data.consensus : [];
  const consensusHtml = consensusList.length > 0
    ? consensusList.slice(0, 6).map(item => `
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
          <span>${escapeHtml(item.title)}</span>
          <span class="text-[10px] text-emerald-200 font-mono">(${item.count}/4)</span>
        </span>
      `).join('')
    : '<span class="text-xs text-slate-400">Setiap algoritma menghasilkan kandidat unik yang berbeda.</span>';

  const sourceCard = document.getElementById('dm-source-card');
  sourceCard.innerHTML = `
    <div class="flex items-center gap-4 min-w-0">
      <img
        src="${escapeHtml(imageUrl)}"
        alt="${escapeHtml(title)}"
        data-fallback-src="${escapeHtml(fallback)}"
        class="w-16 h-24 rounded-2xl object-cover shrink-0 bg-slate-950 border border-slate-800"
      />
      <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2 mb-1">
          <span class="text-[11px] font-bold uppercase tracking-wider text-cyan-300">Anime Acuan</span>
          <span class="inline-flex items-center gap-1 text-xs font-bold text-amber-300">${ICONS.star}<span>${formatScore(source.score)}</span></span>
          <span class="text-xs text-slate-400">${escapeHtml([source.type, source.year, source.studio].filter(Boolean).join(' • '))}</span>
        </div>
        <h3 class="text-xl font-extrabold text-white truncate">${escapeHtml(title)}</h3>
        <div class="flex flex-wrap gap-1.5 mt-2">${genresHtml}</div>
      </div>
    </div>
    <div class="lg:max-w-md w-full lg:w-auto lg:border-l lg:border-slate-800 lg:pl-5">
      <span class="block text-[10px] font-semibold uppercase tracking-wider text-emerald-400 mb-2">Konsensus Antar Algoritma (Muncul di 2+ Algoritma)</span>
      <div class="flex flex-wrap gap-1.5">${consensusHtml}</div>
    </div>
  `;
  bindImageFallbacks(sourceCard);

  const grid = document.getElementById('dm-compare-grid');
  grid.innerHTML = ALGORITHMS.map(meta => {
    const algoResult = data.algorithms?.[meta.key] || { recommendations: [], stats: {} };
    const items = algoResult.recommendations || [];
    const stats = algoResult.stats || {};
    const palette = ALGO_COLORS[meta.key] || ALGO_COLORS.tfidf_cosine;

    const listHtml = items.map((item, idx) => {
      const recTitle = item.title || item.name;
      const recFallback = createFallbackCover(recTitle);
      const recImg = safeHttpUrl(item.image, recFallback, window.location.origin);
      const isConsensus = Number(item.consensusCount || 1) >= 2;

      return `
        <div class="flex gap-2.5 p-2 rounded-xl bg-slate-950/75 border ${isConsensus ? 'border-emerald-500/35' : 'border-slate-800/80'}">
          <img
            src="${escapeHtml(recImg)}"
            alt="${escapeHtml(recTitle)}"
            loading="lazy"
            data-fallback-src="${escapeHtml(recFallback)}"
            class="w-11 h-16 rounded-lg object-cover shrink-0 bg-slate-900"
          />
          <div class="min-w-0 flex-1">
            <div class="flex items-center justify-between gap-1 text-[10px]">
              <span class="font-mono font-bold text-cyan-300">#${idx + 1} • ${escapeHtml(item.matchScore ?? 0)}%</span>
              <span class="inline-flex items-center gap-0.5 font-bold text-amber-300">${ICONS.star}<span>${formatScore(item.score)}</span></span>
            </div>
            <p class="text-xs font-bold text-white line-clamp-2 leading-snug mt-0.5">${escapeHtml(recTitle)}</p>
            <div class="flex flex-wrap items-center gap-1.5 mt-1 text-[10px] text-slate-400">
              <span>Genre ${escapeHtml(item.genreOverlap ?? 0)}%</span>
              ${isConsensus
                ? `<span class="px-1.5 py-0.2 rounded bg-emerald-500/15 text-emerald-300 font-semibold">${item.consensusCount}/4</span>`
                : ''}
            </div>
          </div>
        </div>
      `;
    }).join('');

    return `
      <div class="rounded-3xl bg-slate-900/90 border ${palette.ring} p-4 flex flex-col gap-3">
        <div class="pb-3 border-b border-slate-800/90">
          <span class="inline-block px-2 py-0.5 rounded-md text-[10px] font-bold border ${palette.badge} mb-1.5">${escapeHtml(meta.role)}</span>
          <h3 class="text-sm font-extrabold text-white">${escapeHtml(meta.short_name)}</h3>
          <div class="grid grid-cols-3 gap-1.5 mt-2.5 text-center">
            <div class="rounded-lg bg-slate-950/80 p-1.5 border border-slate-800/80">
              <span class="block text-[9px] uppercase text-slate-500">Avg Sim</span>
              <span class="text-xs font-mono font-bold text-cyan-300">${stats.avg_similarity ?? 0}%</span>
            </div>
            <div class="rounded-lg bg-slate-950/80 p-1.5 border border-slate-800/80">
              <span class="block text-[9px] uppercase text-slate-500">Avg Skor</span>
              <span class="text-xs font-mono font-bold text-amber-300">${Number(stats.avg_score ?? 0).toFixed(2)}</span>
            </div>
            <div class="rounded-lg bg-slate-950/80 p-1.5 border border-slate-800/80">
              <span class="block text-[9px] uppercase text-slate-500">Genre</span>
              <span class="text-xs font-mono font-bold text-violet-300">${stats.avg_genre_overlap ?? 0}%</span>
            </div>
          </div>
        </div>
        <div class="space-y-2">${listHtml}</div>
      </div>
    `;
  }).join('');

  bindImageFallbacks(grid);
  highlightPresetButton(source.id);
  document.getElementById('dm-status').textContent = `Perbandingan 4 algoritma untuk ${title} dimuat.`;
}

async function loadComparison(animeId) {
  compareController?.abort();
  compareController = new AbortController();
  const requestId = ++compareRequestId;

  const loadingEl = document.getElementById('dm-compare-loading');
  const gridEl = document.getElementById('dm-compare-grid');
  loadingEl.classList.remove('hidden');
  gridEl.classList.add('opacity-50');

  try {
    const res = await fetch(compareUrl(animeId), { signal: compareController.signal });
    if (requestId !== compareRequestId) return;
    if (!res.ok) throw new Error(`HTTP ${res.status}`);

    const data = await res.json();
    if (requestId !== compareRequestId) return;

    renderComparison(data);
  } catch (err) {
    if (err.name === 'AbortError') return;
    console.error('Failed to load algorithm comparison:', err);
  } finally {
    if (requestId === compareRequestId) {
      loadingEl.classList.add('hidden');
      gridEl.classList.remove('opacity-50');
    }
  }
}

function initComparatorSearch() {
  const input = document.getElementById('dm-anime-search');
  const dropdown = document.getElementById('dm-autocomplete');
  let debounceTimer = null;
  let searchController = null;
  let results = [];

  const setOpen = isOpen => {
    dropdown.classList.toggle('hidden', !isOpen);
    input.setAttribute('aria-expanded', String(isOpen));
  };

  input.addEventListener('input', event => {
    const query = event.target.value.trim();
    clearTimeout(debounceTimer);
    searchController?.abort();

    if (!query) {
      results = [];
      setOpen(false);
      return;
    }

    debounceTimer = setTimeout(async () => {
      searchController = new AbortController();
      try {
        const res = await fetch(searchUrl(query), { signal: searchController.signal });
        if (!res.ok) return;
        const matches = await res.json();
        results = Array.isArray(matches) ? matches : [];

        if (results.length === 0) {
          dropdown.innerHTML = '<div class="p-3 text-xs text-slate-400">Judul tidak ditemukan di dataset lokal (5.000 anime).</div>';
          setOpen(true);
          return;
        }

        dropdown.innerHTML = results.map((anime, index) => {
          const title = anime.title || anime.name;
          const fallback = createFallbackCover(title);
          const img = safeHttpUrl(anime.image, fallback, window.location.origin);

          return `
            <button type="button" role="option" data-dm-pick="${index}" class="w-full flex items-center gap-3 p-2.5 text-left hover:bg-slate-800/90 transition-colors">
              <img src="${escapeHtml(img)}" alt="${escapeHtml(title)}" data-fallback-src="${escapeHtml(fallback)}" class="w-9 h-12 rounded-lg object-cover shrink-0 bg-slate-950" />
              <div class="min-w-0 flex-1">
                <p class="text-xs font-bold text-white truncate">${escapeHtml(title)}</p>
                <p class="text-[11px] text-slate-400 truncate">${escapeHtml([anime.type, anime.year].filter(Boolean).join(' • '))}</p>
              </div>
              <span class="inline-flex items-center gap-0.5 text-xs font-bold text-amber-300 shrink-0">${ICONS.star}<span>${formatScore(anime.score)}</span></span>
            </button>
          `;
        }).join('');

        dropdown.querySelectorAll('[data-dm-pick]').forEach(btn => {
          btn.addEventListener('click', () => {
            const picked = results[Number(btn.dataset.dmPick)];
            if (!picked) return;
            input.value = picked.title || picked.name;
            setOpen(false);
            loadComparison(picked.id);
          });
        });

        bindImageFallbacks(dropdown);
        setOpen(true);
      } catch (err) {
        if (err.name !== 'AbortError') console.warn('Comparator search failed:', err);
      }
    }, 220);
  });

  input.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
      setOpen(false);
    } else if (event.key === 'Enter' && results.length > 0) {
      event.preventDefault();
      input.value = results[0].title || results[0].name;
      setOpen(false);
      loadComparison(results[0].id);
    }
  });

  document.addEventListener('click', event => {
    if (!document.getElementById('dm-search-container').contains(event.target)) {
      setOpen(false);
    }
  });
}

window.addEventListener('DOMContentLoaded', () => {
  renderMetricTabs();
  renderMetricChart();
  renderMetricsTable();
  renderEdaCharts();
  initComparatorSearch();

  document.querySelectorAll('.dm-preset-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const id = Number(btn.dataset.presetId);
      document.getElementById('dm-anime-search').value = btn.textContent.trim();
      loadComparison(id);
    });
  });

  if (bootstrap.initialComparison) {
    renderComparison(bootstrap.initialComparison);
  }
});
