<!DOCTYPE html>
<html lang="id" class="dark scroll-smooth">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <meta name="description" content="AniMatch — Sistem rekomendasi anime hybrid berbasis Content-Based Filtering (TF-IDF & Cosine Similarity) dengan pencarian lokal instan dan live fallback Jikan API." />
  <title>AniMatch — Sistem Rekomendasi Anime Modern</title>
  @fonts
  @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-[#0F172A] text-slate-100 font-sans antialiased overflow-x-hidden selection:bg-[#8B5CF6] selection:text-white">
  <a href="#recommendations-section" class="fixed left-4 top-4 z-[100] -translate-y-24 rounded-xl bg-white px-4 py-2 text-sm font-bold text-slate-950 shadow-xl transition-transform focus:translate-y-0">
    Lewati ke hasil rekomendasi
  </a>
  <p id="app-status" class="sr-only" role="status" aria-live="polite" aria-atomic="true"></p>

  <!-- ==================== SPLIT HERO SECTION ==================== -->
  <section class="relative min-h-[92vh] w-full flex flex-col lg:flex-row overflow-hidden border-b border-slate-800/80">

    <!-- LEFT PANEL (60% Desktop Width): Solid Dark Background + Navbar + Search -->
    <div class="relative z-20 w-full lg:w-[60%] bg-[#0F172A] flex flex-col justify-between px-6 sm:px-10 lg:px-16 py-6 lg:py-10">

      <!-- Navbar -->
      <header class="flex items-center justify-between">
        <a id="reset-home-link" href="#recommendations-section" class="flex items-center gap-3 group" aria-label="AniMatch, tampilkan rekomendasi awal">
          <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-[#8B5CF6] to-[#06B6D4] flex items-center justify-center shadow-lg shadow-violet-500/25 group-hover:scale-105 transition-transform">
            <svg aria-hidden="true" class="w-5 h-5 text-white" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M5 3l14 9-14 9V3z" />
            </svg>
          </div>
          <div>
            <span class="text-xl font-extrabold tracking-tight bg-gradient-to-r from-white via-slate-100 to-cyan-300 bg-clip-text text-transparent">AniMatch</span>
            <span class="hidden sm:inline-block ml-2 text-[11px] font-semibold uppercase tracking-wider px-2 py-0.5 rounded-full bg-violet-500/15 text-violet-300 border border-violet-500/30">AI Hybrid</span>
          </div>
        </a>

        <nav class="flex items-center gap-3 sm:gap-5 text-sm text-slate-400" aria-label="Navigasi utama">
          <a href="#recommendations-section" class="hover:text-white transition-colors">Eksplorasi</a>
          <a href="{{ route('datamining.index') }}" class="inline-flex items-center gap-1.5 hover:text-cyan-300 transition-colors font-medium text-slate-300">
            <svg aria-hidden="true" class="w-4 h-4 text-violet-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
            </svg>
            <span>Data Mining</span>
          </a>
          <button id="random-anime-btn" type="button" class="px-3.5 py-2 rounded-xl bg-slate-800/80 hover:bg-slate-800 text-slate-200 border border-slate-700/80 hover:border-cyan-500/50 transition-all flex items-center gap-2 text-xs sm:text-sm font-medium disabled:cursor-wait disabled:opacity-60">
            <svg aria-hidden="true" class="w-4 h-4 text-cyan-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M16 3h5v5M4 20L21 3M21 16v5h-5M15 15l6 6M4 4l5 5" />
            </svg>
            <span>Acak Anime</span>
          </button>
        </nav>
      </header>

      <!-- Main Hero Content -->
      <div class="my-auto py-12 lg:py-8 max-w-2xl">
        <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-slate-900/90 border border-slate-800 text-xs font-medium text-cyan-300 mb-6 shadow-sm">
          <span class="w-2 h-2 rounded-full bg-[#06B6D4] animate-pulse"></span>
          <span>Content-Based Filtering + Jikan API + Anime-Planet</span>
        </div>

        <h1 class="text-3xl sm:text-5xl lg:text-[3.25rem] font-extrabold tracking-tight leading-[1.15] text-white mb-5">
          Temukan Anime Berikutnya yang <span class="bg-gradient-to-r from-[#8B5CF6] via-fuchsia-400 to-[#06B6D4] bg-clip-text text-transparent">Paling Cocok</span> Untukmu.
        </h1>

        <p class="text-slate-400 text-base sm:text-lg leading-relaxed mb-8">
          Ketik judul atau singkatan anime favoritmu untuk melihat semua hasil pencariannya sekaligus daftar anime lain yang paling mirip di sampingnya secara instan.
        </p>

        <!-- Smart Search Bar with Autocomplete -->
        <div class="relative w-full max-w-xl z-30" id="search-container">
          <label for="anime-search-input" class="sr-only">Cari judul anime favorit</label>
          <div class="relative flex items-center">
            <div class="absolute left-4 text-slate-400 pointer-events-none" aria-hidden="true">
              <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M16.65 10.825a5.825 5.825 0 11-11.65 0 5.825 5.825 0 0111.65 0z" />
              </svg>
            </div>
            <input
              id="anime-search-input"
              type="text"
              inputmode="search"
              maxlength="100"
              autocomplete="off"
              role="combobox"
              aria-autocomplete="list"
              aria-controls="autocomplete-dropdown"
              aria-expanded="false"
              placeholder="Cari judul anime... (misal: Naruto, AOT, Frieren, Steins;Gate)"
              class="w-full pl-12 pr-28 py-4 rounded-2xl bg-slate-900/95 border border-slate-700/90 focus:border-[#8B5CF6] focus:ring-4 focus:ring-violet-500/20 text-white placeholder-slate-500 text-sm sm:text-base outline-none transition-all shadow-2xl shadow-black/40"
            />
            <button
              id="search-submit-btn"
              type="button"
              class="absolute right-2 px-4 py-2.5 rounded-xl bg-gradient-to-r from-[#8B5CF6] to-[#06B6D4] hover:opacity-95 active:scale-95 text-white font-semibold text-xs sm:text-sm shadow-lg shadow-violet-600/25 transition-all disabled:cursor-wait disabled:opacity-60"
            >
              Cari Anime
            </button>
          </div>

          <!-- Autocomplete Dropdown -->
          <div
            id="autocomplete-dropdown"
            role="listbox"
            aria-label="Saran judul anime"
            class="hidden absolute left-0 right-0 mt-2 rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-slate-700/90 shadow-2xl overflow-hidden max-h-80 overflow-y-auto divide-y divide-slate-800/80"
          >
            <!-- Populated dynamically via JS -->
          </div>
        </div>

        <!-- Quick Genre Filter Pills -->
        <div class="mt-6">
          <p class="text-xs font-medium text-slate-500 uppercase tracking-wider mb-3">Atau eksplorasi cepat berdasarkan genre:</p>
          <div class="flex flex-wrap gap-2" id="genre-pills" role="group" aria-label="Filter cepat berdasarkan genre">
            <button type="button" data-genre="All" aria-pressed="true" class="genre-pill active px-4 py-2 rounded-xl text-xs sm:text-sm font-medium bg-[#8B5CF6] text-white border border-violet-400/50 shadow-md shadow-violet-500/25 transition-all">
              Semua Anime
            </button>
            <button type="button" data-genre="Action" aria-pressed="false" class="genre-pill px-4 py-2 rounded-xl text-xs sm:text-sm font-medium bg-slate-800/80 text-slate-300 hover:bg-slate-800 hover:text-white border border-slate-700/70 transition-all">
              Action
            </button>
            <button type="button" data-genre="Fantasy" aria-pressed="false" class="genre-pill px-4 py-2 rounded-xl text-xs sm:text-sm font-medium bg-slate-800/80 text-slate-300 hover:bg-slate-800 hover:text-white border border-slate-700/70 transition-all">
              Fantasy
            </button>
            <button type="button" data-genre="Slice of Life" aria-pressed="false" class="genre-pill px-4 py-2 rounded-xl text-xs sm:text-sm font-medium bg-slate-800/80 text-slate-300 hover:bg-slate-800 hover:text-white border border-slate-700/70 transition-all">
              Slice of Life
            </button>
            <button type="button" data-genre="Sci-Fi" aria-pressed="false" class="genre-pill px-4 py-2 rounded-xl text-xs sm:text-sm font-medium bg-slate-800/80 text-slate-300 hover:bg-slate-800 hover:text-white border border-slate-700/70 transition-all">
              Sci-Fi
            </button>
            <button type="button" data-genre="Romance" aria-pressed="false" class="genre-pill px-4 py-2 rounded-xl text-xs sm:text-sm font-medium bg-slate-800/80 text-slate-300 hover:bg-slate-800 hover:text-white border border-slate-700/70 transition-all">
              Romance
            </button>
          </div>
        </div>
      </div>

      <!-- Subtle Stats Footer in Hero -->
      <div class="flex flex-wrap items-center gap-6 pt-4 border-t border-slate-800/70 text-xs text-slate-400">
        <div class="flex items-center gap-2">
          <span class="text-cyan-400 font-bold text-sm">{{ number_format($totalCount ?? 5000) }}</span>
          <span>Dataset Bersih (Kaggle)</span>
        </div>
        <div class="flex items-center gap-2">
          <span class="text-violet-400 font-bold text-sm">Cosine Similarity</span>
          <span>TF-IDF Recommendation</span>
        </div>
        <div class="flex items-center gap-2">
          <span class="text-amber-400 font-bold text-sm">Anime-Planet</span>
          <span>Direct Linking</span>
        </div>
        <div class="flex items-center gap-2">
          <span class="text-emerald-400 font-bold text-sm">Jikan v4 API</span>
          <span>Live Fallback Search</span>
        </div>
      </div>
    </div>

    <!-- RIGHT PANEL (40-45% Desktop Width): Angled 4-Column Alternating Marquee Poster Wall -->
    <div class="relative w-full lg:w-[42%] lg:-ml-[2%] h-[360px] sm:h-[420px] lg:h-auto overflow-hidden bg-[#0F172A] poster-wall select-none">

      <!-- Angled 4-Column Grid Container -->
      <div class="angled-grid-wrapper absolute inset-[-18%] grid grid-cols-4 gap-3 sm:gap-4 p-2">
        <div class="flex flex-col gap-3 sm:gap-4 marquee-up" id="marquee-col-1"></div>
        <div class="flex flex-col gap-3 sm:gap-4 marquee-down" id="marquee-col-2"></div>
        <div class="flex flex-col gap-3 sm:gap-4 marquee-up-slow" id="marquee-col-3"></div>
        <div class="flex flex-col gap-3 sm:gap-4 marquee-down-slow" id="marquee-col-4"></div>
      </div>

      <!-- Seamless Left Gradient Blend (Merges into #0F172A Left Panel) -->
      <div class="hidden lg:block pointer-events-none absolute inset-y-0 left-0 w-44 mask-fade-left z-10"></div>

      <!-- Seamless Top & Bottom Gradient Blend -->
      <div class="pointer-events-none absolute inset-0 mask-fade-vertical z-10"></div>

      <!-- Subtle Violet/Cyan Ambient Glow -->
      <div class="pointer-events-none absolute -bottom-16 -right-16 w-72 h-72 rounded-full bg-violet-600/20 blur-3xl z-10"></div>
      <div class="pointer-events-none absolute top-10 right-10 w-56 h-56 rounded-full bg-cyan-500/15 blur-3xl z-10"></div>
    </div>
  </section>

  <!-- ==================== MAIN RECOMMENDATION & SEARCH SECTION ==================== -->
  <main id="recommendations-section" class="max-w-7xl mx-auto px-6 sm:px-10 py-14 sm:py-20">

    <!-- Section Header & Active Context Banner -->
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4 mb-6">
      <div>
        <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-cyan-400 mb-2">
          <span id="section-kicker">Rekomendasi Terkurasi</span>
        </div>
        <h2 id="section-title" tabindex="-1" class="text-2xl sm:text-3xl font-bold text-white outline-none">
          Anime dengan Rating Tertinggi
        </h2>
        <p id="section-subtitle" class="text-slate-400 text-sm sm:text-base mt-1">
          Klik salah satu kartu anime untuk melihat detail lengkap atau mencari anime yang mirip dengannya.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-3">
        <!-- Mobile Quick Jump to Sidebar Recommendations -->
        <a
          id="mobile-recommendations-jump"
          href="#recommendation-sidebar"
          class="hidden lg:hidden items-center gap-2 px-3.5 py-2 rounded-xl bg-violet-500/15 border border-violet-500/40 text-xs font-semibold text-violet-200 hover:bg-violet-500/25 transition-colors"
        >
          <svg aria-hidden="true" class="w-4 h-4 text-violet-300" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
          </svg>
          <span>Lihat Rekomendasi Match</span>
        </a>

        <!-- Active Reference Pill (Shown when split search/recommendation mode is active) -->
        <div id="active-reference-box" role="status" class="hidden items-center gap-3 px-4 py-2.5 rounded-2xl bg-slate-900 border border-violet-500/40 shadow-lg shadow-violet-500/10">
          <div class="text-xs">
            <span class="text-slate-400 block">Acuan rekomendasi match:</span>
            <span id="active-reference-name" class="text-white font-bold text-sm">Naruto</span>
          </div>
          <button id="reset-filter-btn" type="button" class="p-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white transition-colors" title="Reset Pencarian" aria-label="Hapus anime acuan dan reset hasil">
            <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
      </div>
    </div>

    <!-- Exploration Filter Toolbar (Browse Mode: All Genres + Type + Sort) -->
    <div id="browse-toolbar" class="relative z-20 mb-8 p-4 rounded-2xl bg-slate-900/75 border border-slate-800/90 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 flex-1">
        <!-- Custom Genre Dropdown -->
        <div class="relative" data-filter-dropdown="genre">
          <span id="genre-dropdown-label-heading" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Genre</span>
          <button
            id="genre-dropdown-btn"
            type="button"
            data-dropdown-trigger
            aria-haspopup="listbox"
            aria-expanded="false"
            aria-labelledby="genre-dropdown-label-heading genre-dropdown-value"
            aria-controls="genre-dropdown-menu"
            class="w-full flex items-center justify-between gap-2 rounded-xl bg-slate-950/90 border border-slate-700/80 hover:border-slate-600 px-3.5 py-2.5 text-sm text-slate-100 transition-colors text-left"
          >
            <span id="genre-dropdown-value" data-dropdown-label class="truncate">Semua Genre ({{ count($availableGenres ?? []) }})</span>
            <svg aria-hidden="true" data-dropdown-chevron class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
            </svg>
          </button>
          <div
            id="genre-dropdown-menu"
            data-dropdown-menu
            role="listbox"
            aria-labelledby="genre-dropdown-label-heading"
            class="hidden absolute left-0 right-0 top-full mt-2 z-40 rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-slate-700/90 shadow-2xl shadow-black/60 max-h-64 overflow-y-auto p-1.5 space-y-0.5"
          >
            <button type="button" role="option" data-dropdown-option data-value="All" aria-selected="true" class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm text-left transition-colors bg-violet-500/20 text-violet-200 font-semibold">
              <span class="truncate">Semua Genre ({{ count($availableGenres ?? []) }})</span>
              <svg aria-hidden="true" data-option-check class="w-4 h-4 text-violet-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
              </svg>
            </button>
            @foreach (($availableGenres ?? []) as $genreOption)
              <button type="button" role="option" data-dropdown-option data-value="{{ $genreOption }}" aria-selected="false" class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm text-left transition-colors text-slate-300 hover:bg-slate-800/90 hover:text-white">
                <span class="truncate">{{ $genreOption }}</span>
                <svg aria-hidden="true" data-option-check class="hidden w-4 h-4 text-violet-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                </svg>
              </button>
            @endforeach
          </div>
        </div>

        <!-- Custom Type Dropdown -->
        <div class="relative" data-filter-dropdown="type">
          <span id="type-dropdown-label-heading" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Tipe Tayangan</span>
          <button
            id="type-dropdown-btn"
            type="button"
            data-dropdown-trigger
            aria-haspopup="listbox"
            aria-expanded="false"
            aria-labelledby="type-dropdown-label-heading type-dropdown-value"
            aria-controls="type-dropdown-menu"
            class="w-full flex items-center justify-between gap-2 rounded-xl bg-slate-950/90 border border-slate-700/80 hover:border-slate-600 px-3.5 py-2.5 text-sm text-slate-100 transition-colors text-left"
          >
            <span id="type-dropdown-value" data-dropdown-label class="truncate">Semua Tipe</span>
            <svg aria-hidden="true" data-dropdown-chevron class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
            </svg>
          </button>
          <div
            id="type-dropdown-menu"
            data-dropdown-menu
            role="listbox"
            aria-labelledby="type-dropdown-label-heading"
            class="hidden absolute left-0 right-0 top-full mt-2 z-40 rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-slate-700/90 shadow-2xl shadow-black/60 max-h-64 overflow-y-auto p-1.5 space-y-0.5"
          >
            <button type="button" role="option" data-dropdown-option data-value="All" aria-selected="true" class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm text-left transition-colors bg-violet-500/20 text-violet-200 font-semibold">
              <span class="truncate">Semua Tipe</span>
              <svg aria-hidden="true" data-option-check class="w-4 h-4 text-violet-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
              </svg>
            </button>
            @foreach (($availableTypes ?? []) as $typeOption)
              <button type="button" role="option" data-dropdown-option data-value="{{ $typeOption }}" aria-selected="false" class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm text-left transition-colors text-slate-300 hover:bg-slate-800/90 hover:text-white">
                <span class="truncate">{{ $typeOption }}</span>
                <svg aria-hidden="true" data-option-check class="hidden w-4 h-4 text-violet-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                </svg>
              </button>
            @endforeach
          </div>
        </div>

        <!-- Custom Sort Dropdown -->
        <div class="relative" data-filter-dropdown="sort">
          <span id="sort-dropdown-label-heading" class="block text-[11px] font-semibold uppercase tracking-wider text-slate-400 mb-1.5">Urutkan</span>
          <button
            id="sort-dropdown-btn"
            type="button"
            data-dropdown-trigger
            aria-haspopup="listbox"
            aria-expanded="false"
            aria-labelledby="sort-dropdown-label-heading sort-dropdown-value"
            aria-controls="sort-dropdown-menu"
            class="w-full flex items-center justify-between gap-2 rounded-xl bg-slate-950/90 border border-slate-700/80 hover:border-slate-600 px-3.5 py-2.5 text-sm text-slate-100 transition-colors text-left"
          >
            <span id="sort-dropdown-value" data-dropdown-label class="truncate">Rating Tertinggi</span>
            <svg aria-hidden="true" data-dropdown-chevron class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
            </svg>
          </button>
          <div
            id="sort-dropdown-menu"
            data-dropdown-menu
            role="listbox"
            aria-labelledby="sort-dropdown-label-heading"
            class="hidden absolute left-0 right-0 top-full mt-2 z-40 rounded-2xl bg-slate-900/95 backdrop-blur-xl border border-slate-700/90 shadow-2xl shadow-black/60 max-h-64 overflow-y-auto p-1.5 space-y-0.5"
          >
            <button type="button" role="option" data-dropdown-option data-value="score" aria-selected="true" class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm text-left transition-colors bg-violet-500/20 text-violet-200 font-semibold">
              <span class="truncate">Rating Tertinggi</span>
              <svg aria-hidden="true" data-option-check class="w-4 h-4 text-violet-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
              </svg>
            </button>
            <button type="button" role="option" data-dropdown-option data-value="popular" aria-selected="false" class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm text-left transition-colors text-slate-300 hover:bg-slate-800/90 hover:text-white">
              <span class="truncate">Paling Populer</span>
              <svg aria-hidden="true" data-option-check class="hidden w-4 h-4 text-violet-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
              </svg>
            </button>
            <button type="button" role="option" data-dropdown-option data-value="newest" aria-selected="false" class="w-full flex items-center justify-between gap-2 px-3 py-2 rounded-xl text-sm text-left transition-colors text-slate-300 hover:bg-slate-800/90 hover:text-white">
              <span class="truncate">Rilis Terbaru</span>
              <svg aria-hidden="true" data-option-check class="hidden w-4 h-4 text-violet-300 shrink-0" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
              </svg>
            </button>
          </div>
        </div>
      </div>

      <button
        id="toolbar-reset-btn"
        type="button"
        class="hidden px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 border border-slate-700/80 text-xs sm:text-sm font-medium transition-colors shrink-0"
      >
        Reset Filter
      </button>
    </div>

    <!-- Loading Indicator -->
    <div id="loading-banner" role="status" aria-live="polite" aria-atomic="true" class="hidden mb-8 p-4 rounded-2xl bg-slate-900/90 border border-cyan-500/30 flex items-center gap-3 text-sm text-cyan-300">
      <svg aria-hidden="true" class="w-5 h-5 animate-spin text-cyan-400" fill="none" viewBox="0 0 24 24">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
      </svg>
      <span id="loading-text">Mencari anime di dataset lokal &amp; Jikan API...</span>
    </div>

    <!-- Inline Error Alert -->
    <div id="error-banner" role="alert" class="hidden mb-8 p-4 rounded-2xl bg-rose-950/60 border border-rose-500/40 text-sm text-rose-200 flex items-center justify-between gap-4">
      <span id="error-text">Terjadi kendala saat memuat data. Silakan coba lagi.</span>
      <button id="error-dismiss-btn" type="button" class="text-xs font-semibold text-rose-200 hover:text-white underline shrink-0">
        Tutup
      </button>
    </div>

    <!-- Workspace Layout: Full 4-col grid in Browse mode, 2-col split (Search Results Left | Matched Recommendations Right) in Search/Match mode -->
    <div id="results-layout" class="grid grid-cols-1 gap-8 items-start">
      <!-- LEFT / MAIN COLUMN -->
      <div id="search-results-column" class="min-w-0">
        <div id="anime-grid" aria-label="Daftar anime" aria-busy="false" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
          <!-- Cards injected dynamically via JS -->
        </div>

        <div id="pagination-controls" class="hidden flex-col sm:flex-row items-center justify-center gap-3 pt-10">
          <span id="pagination-status" class="text-xs text-slate-500" aria-live="polite"></span>
          <button
            id="load-more-btn"
            type="button"
            class="rounded-xl border border-cyan-500/30 bg-slate-900 px-5 py-2.5 text-sm font-semibold text-cyan-300 transition-colors hover:border-cyan-400/60 hover:bg-slate-800 hover:text-white disabled:cursor-not-allowed disabled:opacity-50"
          >
            Muat Lebih Banyak
          </button>
        </div>
      </div>

      <!-- RIGHT SIDEBAR: Matched Anime Recommendations (Shown in Split Search/Match Mode) -->
      <aside
        id="recommendation-sidebar"
        aria-label="Rekomendasi anime yang mirip"
        class="hidden lg:col-span-4 lg:sticky lg:top-6 rounded-3xl bg-slate-900/90 backdrop-blur-xl border border-violet-500/30 p-5 shadow-2xl shadow-violet-950/30"
      >
        <div class="pb-4 mb-4 border-b border-slate-800/90">
          <div class="flex items-center justify-between gap-2 mb-2">
            <span id="sidebar-method-badge" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-bold bg-violet-500/15 text-violet-300 border border-violet-500/30">
              Cosine Similarity • TF-IDF
            </span>
            <span id="sidebar-count-badge" class="text-xs font-semibold text-cyan-300"></span>
          </div>
          <h3 id="sidebar-title" class="text-lg font-extrabold text-white leading-snug">
            Rekomendasi Match
          </h3>
          <p id="sidebar-subtitle" class="text-xs text-slate-400 mt-1 leading-relaxed">
            Anime lain yang paling cocok dengan pilihanmu berdasarkan genre, sinopsis, dan studio.
          </p>
        </div>

        <!-- Sidebar Loading State -->
        <div id="sidebar-loading" role="status" aria-live="polite" class="hidden py-10 flex flex-col items-center justify-center gap-3 text-xs text-cyan-300">
          <svg aria-hidden="true" class="w-6 h-6 animate-spin text-cyan-400" fill="none" viewBox="0 0 24 24">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
          </svg>
          <span>Menghitung anime yang paling cocok...</span>
        </div>

        <!-- Matched Recommendations Vertical List -->
        <div id="recommendation-list" aria-busy="false" class="space-y-3 lg:max-h-[72vh] lg:overflow-y-auto pr-1">
          <!-- Populated dynamically via JS -->
        </div>
      </aside>
    </div>
  </main>

  <!-- ==================== FOOTER ==================== -->
  <footer class="border-t border-slate-800/80 py-8 px-6 text-center text-xs text-slate-500">
    <p>Sistem Rekomendasi Anime <span class="text-slate-300 font-semibold">AniMatch</span> — Hybrid Dataset Bersih + TF-IDF Cosine Similarity + Integrasi Anime-Planet &amp; Jikan API.</p>
  </footer>

  <!-- ==================== GLASSMORPHISM DETAIL MODAL ==================== -->
  <div id="detail-modal" role="dialog" aria-modal="true" aria-labelledby="modal-title" aria-describedby="modal-synopsis" aria-hidden="true" class="fixed inset-0 z-50 hidden items-center justify-center p-4 sm:p-6">
    <!-- Backdrop -->
    <button type="button" data-modal-close class="absolute inset-0 bg-slate-950/80 backdrop-blur-md transition-opacity" aria-label="Tutup detail anime"></button>

    <!-- Modal Card -->
    <div id="modal-panel" tabindex="-1" class="relative z-10 max-h-[calc(100dvh-2rem)] w-full max-w-3xl overflow-y-auto rounded-3xl bg-slate-900/90 backdrop-blur-2xl border border-slate-700/80 shadow-2xl animate-[fadeIn_0.2s_ease-out]">
      <!-- Close Button -->
      <button id="modal-close-btn" type="button" data-modal-close class="absolute top-4 right-4 z-20 w-9 h-9 rounded-full bg-slate-950/70 hover:bg-slate-800 text-slate-300 hover:text-white border border-slate-700/70 flex items-center justify-center transition-colors" aria-label="Tutup detail anime">
        <svg aria-hidden="true" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
        </svg>
      </button>

      <div class="flex flex-col md:flex-row">
        <!-- Left Cover Image -->
        <div class="w-full md:w-2/5 relative bg-slate-950 aspect-[2/3] md:aspect-auto">
          <img id="modal-poster" src="" alt="Cover Anime" class="w-full h-full object-cover" />
          <div class="absolute inset-0 bg-gradient-to-t from-slate-900 via-transparent to-transparent md:hidden"></div>
        </div>

        <!-- Right Details -->
        <div class="w-full md:w-3/5 p-6 sm:p-8 flex flex-col justify-between">
          <div>
            <!-- Badges Row -->
            <div class="flex flex-wrap items-center gap-2 mb-3">
              <span id="modal-match-badge" class="px-3 py-1 rounded-full text-xs font-bold bg-cyan-500/15 text-cyan-300 border border-cyan-500/30">
                Dataset Lokal
              </span>
              <span id="modal-score-badge" class="inline-flex items-center gap-1 px-3 py-1 rounded-full text-xs font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                <svg aria-hidden="true" class="w-3.5 h-3.5 fill-current" viewBox="0 0 20 20">
                  <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z" />
                </svg>
                <span id="modal-score-value">8.75</span>
              </span>
              <span id="modal-year-badge" class="px-2.5 py-1 rounded-full text-xs font-medium bg-slate-800 text-slate-300">
                Tahun N/A
              </span>
              <span id="modal-type-badge" class="hidden px-2.5 py-1 rounded-full text-xs font-medium bg-slate-800 text-slate-300">
                TV
              </span>
            </div>

            <h3 id="modal-title" class="text-2xl sm:text-3xl font-extrabold text-white leading-tight mb-3">
              Judul Anime
            </h3>

            <!-- Metadata Grid -->
            <div class="grid grid-cols-2 gap-3 p-3.5 rounded-2xl bg-slate-950/60 border border-slate-800/80 mb-4 text-xs">
              <div>
                <span class="text-slate-500 block">Studio</span>
                <span id="modal-studio" class="text-slate-200 font-semibold">Studio</span>
              </div>
              <div>
                <span class="text-slate-500 block">Jumlah Episode</span>
                <span id="modal-episodes" class="text-slate-200 font-semibold">Episode tidak tersedia</span>
              </div>
            </div>

            <!-- Genres -->
            <div id="modal-genres" class="flex flex-wrap gap-1.5 mb-4"></div>

            <!-- Synopsis -->
            <div class="max-h-36 overflow-y-auto pr-1 text-sm text-slate-300 leading-relaxed mb-6">
              <p id="modal-synopsis">Sinopsis anime akan tampil di sini.</p>
            </div>
          </div>

          <!-- Action Buttons -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-4 border-t border-slate-800">
            <button id="modal-find-similar-btn" type="button" class="sm:col-span-2 py-3 px-4 rounded-xl bg-gradient-to-r from-[#8B5CF6] to-[#06B6D4] hover:opacity-95 active:scale-[0.99] text-white font-bold text-xs sm:text-sm shadow-lg shadow-violet-600/25 transition-all flex items-center justify-center gap-2">
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z" />
              </svg>
              <span>Tampilkan Rekomendasi Mirip Ini</span>
            </button>
            <a id="modal-samehadaku-btn" href="#" target="_blank" rel="noopener noreferrer" class="py-2.5 px-4 rounded-xl bg-gradient-to-r from-red-600 to-rose-600 hover:opacity-95 text-white font-bold text-xs sm:text-sm shadow-lg shadow-red-600/30 transition-all flex items-center justify-center gap-2">
              <svg aria-hidden="true" class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                <path d="M6.3 2.841A1.5 1.5 0 004 4.11V15.89a1.5 1.5 0 002.3 1.269l9.344-5.89a1.5 1.5 0 000-2.538L6.3 2.84z" />
              </svg>
              <span>Nonton di Samehadaku</span>
            </a>
            <a id="modal-anime-planet-btn" href="#" target="_blank" rel="noopener noreferrer" class="py-2.5 px-4 rounded-xl bg-slate-800 hover:bg-slate-700 text-cyan-300 hover:text-white border border-cyan-500/30 font-semibold text-xs sm:text-sm transition-colors flex items-center justify-center gap-2">
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
              </svg>
              <span>Info Anime-Planet</span>
            </a>
            <a id="modal-trailer-btn" href="#" target="_blank" rel="noopener noreferrer" class="hidden py-2.5 px-4 rounded-xl bg-slate-800 hover:bg-slate-700 text-amber-300 hover:text-white border border-amber-500/30 font-semibold text-xs sm:text-sm transition-colors items-center justify-center gap-2">
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
              </svg>
              <span>Tonton Trailer</span>
            </a>
            <button type="button" data-modal-close class="py-2.5 px-4 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 font-medium text-xs sm:text-sm transition-colors">
              Tutup
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap data is JSON only; application logic is bundled by Vite. -->
  <script id="anime-bootstrap" type="application/json">{!! Js::encode([
    'anime' => $topAnime ?? [],
    'initialBrowse' => $initialBrowse ?? null,
    'externalLinks' => config('anime.external_links', []),
    'routes' => [
      'search' => route('anime.search', absolute: false),
      'externalSearch' => route('anime.external-search', absolute: false),
      'browse' => route('anime.browse', absolute: false),
      'random' => route('anime.random', absolute: false),
      'recommendations' => route('anime.recommendations', ['id' => '__ANIME_ID__'], absolute: false),
      'recommendationsByGenres' => route('anime.recommendations.by-genres', absolute: false),
    ],
  ]) !!}</script>
</body>
</html>
