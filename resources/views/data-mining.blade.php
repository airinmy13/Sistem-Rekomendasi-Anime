<!DOCTYPE html>
<html lang="id" class="dark scroll-smooth">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="Dashboard Evaluasi Data Mining AniMatch — Perbandingan kuantitatif dan komparasi langsung 4 algoritma rekomendasi (TF-IDF Cosine, KNN Euclidean, LSA TruncatedSVD, Jaccard Genre) pada 5.000 anime." />
  <title>Dashboard Data Mining — Evaluasi Algoritma AniMatch</title>
  @fonts
  @vite(['resources/css/app.css', 'resources/js/data-mining.js'])
</head>
<body class="bg-[#0F172A] text-slate-100 font-sans antialiased overflow-x-hidden selection:bg-[#8B5CF6] selection:text-white">
  <a href="#dashboard-main" class="fixed left-4 top-4 z-[100] -translate-y-24 rounded-xl bg-white px-4 py-2 text-sm font-bold text-slate-950 shadow-xl transition-transform focus:translate-y-0">
    Lewati ke konten dashboard
  </a>
  <p id="dm-status" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></p>

  <!-- ==================== TOP NAVIGATION ==================== -->
  <header class="sticky top-0 z-40 border-b border-slate-800/80 bg-[#0F172A]/90 backdrop-blur-xl">
    <div class="max-w-7xl mx-auto px-6 sm:px-10 h-16 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3 min-w-0">
        <a href="{{ route('anime.index') }}" class="flex items-center gap-3 group shrink-0">
          <div class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#8B5CF6] to-[#06B6D4] flex items-center justify-center shadow-lg shadow-violet-500/20 group-hover:scale-105 transition-transform">
            <svg aria-hidden="true" class="w-4 h-4 text-white" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
            </svg>
          </div>
          <div class="min-w-0">
            <span class="text-lg font-extrabold tracking-tight text-white">AniMatch</span>
            <span class="hidden sm:inline-block ml-2 text-[11px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded-full bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">Data Mining Lab</span>
          </div>
        </a>
      </div>

      <nav class="flex items-center gap-3 sm:gap-5 text-xs sm:text-sm text-slate-400" aria-label="Navigasi dashboard">
        <a href="#metrics-matrix" class="hidden md:inline hover:text-white transition-colors">Matriks Evaluasi</a>
        <a href="#live-comparator" class="hidden md:inline hover:text-white transition-colors">Komparasi Langsung</a>
        <a href="#eda-section" class="hidden md:inline hover:text-white transition-colors">Profil Dataset</a>
        <a href="{{ route('anime.index') }}" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-800/90 hover:bg-slate-800 text-slate-200 border border-slate-700/80 hover:border-violet-500/50 font-medium transition-colors">
          <svg aria-hidden="true" class="w-4 h-4 text-cyan-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
          </svg>
          <span>Kembali ke AniMatch</span>
        </a>
      </nav>
    </div>
  </header>

  <main id="dashboard-main" class="max-w-7xl mx-auto px-6 sm:px-10 py-10 sm:py-14 space-y-14">

    <!-- ==================== HERO & KPI SUMMARY ==================== -->
    <section>
      <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-6 mb-8">
        <div class="max-w-3xl">
          <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-slate-900 border border-slate-800 text-xs font-medium text-cyan-300 mb-4">
            <span class="w-2 h-2 rounded-full bg-cyan-400"></span>
            <span>Evaluasi Kuantitatif • Top-{{ $benchmark['evaluation_k'] ?? 12 }} pada {{ number_format($benchmark['eda']['total_anime'] ?? 5000) }} Anime</span>
          </div>
          <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight text-white leading-tight">
            Dashboard Perbandingan Algoritma <span class="bg-gradient-to-r from-[#8B5CF6] to-[#06B6D4] bg-clip-text text-transparent">Data Mining</span>
          </h1>
          <p class="text-slate-400 text-sm sm:text-base mt-3 leading-relaxed">
            Evaluasi head-to-head antara empat pendekatan rekomendasi berbasis konten — <strong>Multi-Feature TF-IDF + Cosine</strong>, <strong>KNN Euclidean</strong>, <strong>LSA (TruncatedSVD 100D)</strong>, dan <strong>Jaccard Genre Baseline</strong> — lengkap dengan metrik relevansi, keberagaman, cakupan katalog, dan simulasi langsung pada seluruh dataset.
          </p>
        </div>

        <div class="text-xs text-slate-400 bg-slate-900/80 border border-slate-800 rounded-2xl px-4 py-3 shrink-0">
          <span class="block text-slate-500 uppercase tracking-wider text-[10px] font-semibold">Timestamp Benchmark</span>
          <span class="text-slate-200 font-semibold">{{ $benchmark['generated_at'] ?? '-' }}</span>
        </div>
      </div>

      <!-- KPI Cards -->
      @php
        $totalAnime = (int) ($benchmark['eda']['total_anime'] ?? 5000);
        $algoCount = count($benchmark['algorithms'] ?? []);
        $evalK = (int) ($benchmark['evaluation_k'] ?? 12);
        $totalPairs = $totalAnime * $evalK * $algoCount;
        $lsaAlgo = collect($benchmark['algorithms'] ?? [])->firstWhere('key', 'lsa_svd');
        $tfidfAlgo = collect($benchmark['algorithms'] ?? [])->firstWhere('key', 'tfidf_cosine');
      @endphp
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="rounded-2xl bg-slate-900/85 border border-slate-800/90 p-5">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Dataset Dievaluasi</p>
          <p class="text-2xl sm:text-3xl font-extrabold text-white mt-1">{{ number_format($totalAnime) }}</p>
          <p class="text-xs text-cyan-300 mt-1">{{ $benchmark['eda']['unique_genres'] ?? 19 }} genre bersih • {{ number_format($benchmark['eda']['unique_studios'] ?? 0) }} studio</p>
        </div>

        <div class="rounded-2xl bg-slate-900/85 border border-slate-800/90 p-5">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Pasangan Rekomendasi</p>
          <p class="text-2xl sm:text-3xl font-extrabold text-white mt-1">{{ number_format($totalPairs) }}</p>
          <p class="text-xs text-violet-300 mt-1">{{ $algoCount }} algoritma × {{ number_format($totalAnime) }} × Top-{{ $evalK }}</p>
        </div>

        <div class="rounded-2xl bg-slate-900/85 border border-slate-800/90 p-5">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Dimensi Vektor Fitur</p>
          <p class="text-2xl sm:text-3xl font-extrabold text-white mt-1">{{ number_format($tfidfAlgo['metrics']['feature_dimensions'] ?? 0) }} <span class="text-sm font-semibold text-slate-400">vs 100D</span></p>
          <p class="text-xs text-emerald-300 mt-1">LSA mempertahankan {{ $lsaAlgo['metrics']['explained_variance_pct'] ?? 0 }}% varians</p>
        </div>

        <div class="rounded-2xl bg-slate-900/85 border border-violet-500/40 p-5 shadow-lg shadow-violet-950/30">
          <p class="text-[11px] font-semibold uppercase tracking-wider text-violet-300">Model Produksi AniMatch</p>
          <p class="text-xl sm:text-2xl font-extrabold text-white mt-1">TF-IDF + Cosine</p>
          <p class="text-xs text-amber-300 mt-1">Rating {{ $tfidfAlgo['metrics']['avg_score_quality'] ?? '-' }} • Duplikasi Franchise {{ $tfidfAlgo['metrics']['same_franchise_rate'] ?? 0 }}%</p>
        </div>
      </div>
    </section>

    <!-- ==================== INTERACTIVE METRIC CHART + COMPARISON MATRIX ==================== -->
    <section id="metrics-matrix" class="space-y-6">
      <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-cyan-400">Evaluasi Global (5.000 Anime)</span>
          <h2 class="text-2xl font-bold text-white mt-1">Perbandingan Metrik Per Algoritma</h2>
          <p class="text-sm text-slate-400 mt-1">Pilih metrik di bawah untuk memvisualisasikan trade-off antar algoritma secara langsung.</p>
        </div>
      </div>

      <!-- Metric Selector + Visual Bar Chart Card -->
      <div class="rounded-3xl bg-slate-900/85 border border-slate-800/90 p-6">
        <div id="metric-tabs" class="flex flex-wrap gap-2 mb-6" role="tablist" aria-label="Pilih metrik evaluasi">
          <!-- Populated dynamically by data-mining.js -->
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-center">
          <div id="metric-chart-container" class="lg:col-span-8 space-y-4">
            <!-- Pure SVG horizontal bar chart populated via JS -->
          </div>
          <div class="lg:col-span-4 rounded-2xl bg-slate-950/70 border border-slate-800/90 p-5">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-cyan-400">Analisis Metrik</span>
            <h3 id="metric-insight-title" class="text-base font-bold text-white mt-1"></h3>
            <p id="metric-insight-desc" class="text-xs sm:text-sm text-slate-300 leading-relaxed mt-2"></p>
            <div class="mt-4 pt-3 border-t border-slate-800/80 text-xs text-slate-400">
              <span class="block text-[10px] uppercase tracking-wider text-slate-500 font-semibold">Unggul di Metrik Ini</span>
              <span id="metric-insight-winner" class="text-violet-300 font-bold text-sm mt-0.5 block"></span>
            </div>
          </div>
        </div>
      </div>

      <!-- Full Comparison Table -->
      <div class="rounded-3xl bg-slate-900/85 border border-slate-800/90 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-800/90 flex items-center justify-between gap-4">
          <h3 class="text-base font-bold text-white">Matriks Perbandingan Lengkap (Top-{{ $benchmark['evaluation_k'] ?? 12 }})</h3>
          <span class="text-xs text-slate-400">Nilai terbaik per kolom ditandai warna cyan/emerald</span>
        </div>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
              <tr class="border-b border-slate-800/90 bg-slate-950/60 text-[11px] uppercase tracking-wider text-slate-400">
                <th class="py-3.5 px-5 font-semibold">Algoritma</th>
                <th class="py-3.5 px-4 font-semibold text-right">Genre Relevance</th>
                <th class="py-3.5 px-4 font-semibold text-right">Synopsis Coherence</th>
                <th class="py-3.5 px-4 font-semibold text-right">Catalog Coverage</th>
                <th class="py-3.5 px-4 font-semibold text-right">Diversity (ILD)</th>
                <th class="py-3.5 px-4 font-semibold text-right">Avg Rating</th>
                <th class="py-3.5 px-4 font-semibold text-right">Franchise Dup.</th>
                <th class="py-3.5 px-4 font-semibold text-right">Dimensi</th>
                <th class="py-3.5 px-5 font-semibold text-right">Waktu</th>
              </tr>
            </thead>
            <tbody id="metrics-table-body" class="divide-y divide-slate-800/70">
              <!-- Populated via JS with automatic per-column winner highlight -->
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ==================== LIVE 4-ALGORITHM ANIME COMPARATOR ==================== -->
    <section id="live-comparator" class="space-y-6">
      <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
        <div>
          <span class="text-xs font-semibold uppercase tracking-wider text-violet-400">Simulasi Interaktif (5.000 Anime)</span>
          <h2 class="text-2xl font-bold text-white mt-1">Komparasi Langsung Hasil 4 Algoritma</h2>
          <p class="text-sm text-slate-400 mt-1">Cari anime mana saja (termasuk singkatan seperti <strong>AOT</strong>, <strong>JJK</strong>, <strong>FMAB</strong>) untuk melihat perbedaan Top-8 rekomendasi tiap algoritma secara berdampingan.</p>
        </div>

        <!-- Search Box for Live Comparator -->
        <div class="relative w-full lg:w-96 z-30" id="dm-search-container">
          <label for="dm-anime-search" class="sr-only">Cari anime untuk dibandingkan antar algoritma</label>
          <div class="relative flex items-center">
            <div class="absolute left-3.5 text-slate-400 pointer-events-none" aria-hidden="true">
              <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M16.65 10.825a5.825 5.825 0 11-11.65 0 5.825 5.825 0 0111.65 0z" />
              </svg>
            </div>
            <input
              id="dm-anime-search"
              type="text"
              maxlength="100"
              autocomplete="off"
              role="combobox"
              aria-autocomplete="list"
              aria-controls="dm-autocomplete"
              aria-expanded="false"
              placeholder="Cari anime untuk dibandingkan... (mis. Naruto, AOT)"
              class="w-full pl-10 pr-4 py-2.5 rounded-xl bg-slate-900 border border-slate-700/90 focus:border-[#8B5CF6] focus:ring-2 focus:ring-violet-500/25 text-sm text-white placeholder-slate-500 outline-none"
            />
          </div>
          <div
            id="dm-autocomplete"
            role="listbox"
            aria-label="Saran anime untuk komparasi"
            class="hidden absolute left-0 right-0 top-full mt-2 rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-slate-700/90 shadow-2xl max-h-72 overflow-y-auto divide-y divide-slate-800/80"
          ></div>
        </div>
      </div>

      <!-- Preset Quick Buttons -->
      <div class="flex flex-wrap items-center gap-2">
        <span class="text-xs font-medium text-slate-500 mr-1">Contoh cepat:</span>
        @foreach ($presets as $preset)
          <button
            type="button"
            data-preset-id="{{ $preset['id'] }}"
            class="dm-preset-btn px-3.5 py-1.5 rounded-xl text-xs font-semibold bg-slate-900 text-slate-300 hover:bg-slate-800 hover:text-white border border-slate-700/80 transition-colors"
          >
            {{ $preset['title'] }}
          </button>
        @endforeach
      </div>

      <!-- Selected Source Anime Summary + Consensus Strip -->
      <div id="dm-source-card" class="rounded-3xl bg-slate-900/90 border border-violet-500/35 p-5 flex flex-col lg:flex-row gap-5 items-start lg:items-center justify-between">
        <!-- Populated by JS -->
      </div>

      <!-- Loading Indicator -->
      <div id="dm-compare-loading" role="status" aria-live="polite" class="hidden py-10 flex items-center justify-center gap-3 text-sm text-cyan-300">
        <svg aria-hidden="true" class="w-5 h-5 animate-spin text-cyan-400" fill="none" viewBox="0 0 24 24">
          <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
          <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
        </svg>
        <span>Memuat perbandingan 4 algoritma dari database...</span>
      </div>

      <!-- 4-Column Head-to-Head Comparison Grid -->
      <div id="dm-compare-grid" class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-5">
        <!-- Populated by JS -->
      </div>
    </section>

    <!-- ==================== EXPLORATORY DATA ANALYSIS (EDA) ==================== -->
    <section id="eda-section" class="space-y-6">
      <div>
        <span class="text-xs font-semibold uppercase tracking-wider text-emerald-400">Exploratory Data Analysis (EDA)</span>
        <h2 class="text-2xl font-bold text-white mt-1">Profil &amp; Distribusi Dataset (5.000 Anime)</h2>
        <p class="text-sm text-slate-400 mt-1">Distribusi skor rating, frekuensi genre, tipe tayangan, dan era rilis pada dataset bersih yang menjadi input pemodelan.</p>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-3xl bg-slate-900/85 border border-slate-800/90 p-6">
          <h3 class="text-base font-bold text-white mb-1">Top 12 Genre Terbanyak</h3>
          <p class="text-xs text-slate-400 mb-5">Jumlah kemunculan label genre pada 5.000 anime (multi-label)</p>
          <div id="eda-genres-chart" class="space-y-3"></div>
        </div>

        <div class="space-y-6">
          <div class="rounded-3xl bg-slate-900/85 border border-slate-800/90 p-6">
            <div class="flex items-center justify-between mb-1">
              <h3 class="text-base font-bold text-white">Distribusi Skor Rating MAL</h3>
              <span class="text-xs text-amber-300 font-semibold">Mean {{ $benchmark['eda']['avg_score'] ?? '-' }} • Median {{ $benchmark['eda']['median_score'] ?? '-' }}</span>
            </div>
            <p class="text-xs text-slate-400 mb-5">Sebaran rating pada 5.000 anime terpopuler</p>
            <div id="eda-scores-chart" class="space-y-3"></div>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
            <div class="rounded-3xl bg-slate-900/85 border border-slate-800/90 p-6">
              <h3 class="text-sm font-bold text-white mb-4">Tipe Tayangan</h3>
              <div id="eda-types-chart" class="space-y-2.5"></div>
            </div>
            <div class="rounded-3xl bg-slate-900/85 border border-slate-800/90 p-6">
              <h3 class="text-sm font-bold text-white mb-4">Era Tahun Rilis</h3>
              <div id="eda-era-chart" class="space-y-2.5"></div>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ==================== METHODOLOGY & FORMULAS ==================== -->
    <section class="space-y-6">
      <div>
        <span class="text-xs font-semibold uppercase tracking-wider text-cyan-400">Metodologi &amp; Formulasi Matematis</span>
        <h2 class="text-2xl font-bold text-white mt-1">Ringkasan Cara Kerja 4 Algoritma</h2>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        @foreach (($benchmark['algorithms'] ?? []) as $algo)
          <article class="rounded-3xl bg-slate-900/85 border border-slate-800/90 p-6 flex flex-col justify-between gap-4">
            <div>
              <div class="flex items-center justify-between gap-2 mb-2">
                <span class="text-[11px] font-bold uppercase tracking-wider px-2.5 py-1 rounded-full bg-violet-500/15 text-violet-300 border border-violet-500/30">{{ $algo['role'] }}</span>
                <span class="text-xs text-slate-400">{{ $algo['paradigm'] }}</span>
              </div>
              <h3 class="text-lg font-extrabold text-white">{{ $algo['name'] }}</h3>
              <p class="text-xs sm:text-sm text-slate-300 leading-relaxed mt-2">{{ $algo['description'] }}</p>
            </div>
            <div class="rounded-xl bg-slate-950/80 border border-slate-800/90 px-4 py-2.5 font-mono text-xs text-cyan-300 overflow-x-auto">
              {{ $algo['formula'] }}
            </div>
          </article>
        @endforeach
      </div>
    </section>

  </main>

  <footer class="border-t border-slate-800/80 py-8 px-6 text-center text-xs text-slate-500">
    <p>Dashboard Evaluasi Data Mining <span class="text-slate-300 font-semibold">AniMatch</span> — Evaluasi Empiris 4 Algoritma Content-Based Recommendation.</p>
  </footer>

  <script id="datamining-bootstrap" type="application/json">{!! Js::encode([
    'benchmark' => $benchmark,
    'initialComparison' => $initialComparison,
    'routes' => [
      'search' => route('anime.search', absolute: false),
      'compare' => route('datamining.compare', ['id' => '__ANIME_ID__'], absolute: false),
    ],
  ]) !!}</script>
</body>
</html>
