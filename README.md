# 🎬 AniMatch — Sistem Rekomendasi Anime Berbasis AI Hybrid

<p align="center">
  <strong>Sistem Rekomendasi Anime Modern Berbasis Multi-Feature Content-Based Filtering (TF-IDF &amp; Cosine Similarity) dengan Tampilan Split Hasil Pencarian + Rekomendasi Match serta Integrasi Hybrid Jikan API, Anime-Planet, dan Samehadaku.</strong>
</p>

---

## 🌟 Fitur Utama

- **🔍 Split View Hasil Pencarian + Rekomendasi Match**:
  - Saat mencari judul anime (mis. `Naruto`), **panel kiri** menampilkan semua hasil pencarian yang cocok (seri, sekuel, movie, spin-off), sementara **panel kanan** langsung menampilkan rekomendasi **anime lain yang paling mirip** tanpa duplikasi franchise yang sama.
  - Klik tombol **✨ Match** pada kartu mana pun di hasil pencarian untuk mengganti acuan rekomendasi di panel kanan secara instan.
- **🧠 Mesin Rekomendasi Multi-Feature Content-Based Filtering**:
  - Menggabungkan matriks vektor terpisah untuk **Genre** (token utuh), **Sinopsis** (TF-IDF n-gram 1–2), serta **Studio, Tipe, dan Rating**, lalu menghitung **Cosine Similarity** lintas franchise (bebas self-recommendation & episode recap).
  - Memuat **13.000+ dataset anime bersih** dan menyediakan precomputed recommendations untuk **5.000 anime terpopuler**.
- **🌐 Arsitektur Hybrid + Fallback 5.000 Dataset**:
  - **Dataset Lokal**: Pencarian dan rekomendasi instan melalui stateless API Laravel (`/api/anime/*`).
  - **Jikan API v4 (Server-Side Proxy)**: Jika judul baru tidak ada di dataset lokal, server mengambil data secara aman via `JikanAnimeService` lengkap dengan validasi URL, caching, retry, dan rate limiter khusus — lalu mencocokkan rekomendasinya ke seluruh 5.000 dataset lokal melalui `/api/anime/recommendations/by-genres`.
- **🎨 Antarmuka Modern, Responsif & Aksesibel**:
  - Tema *Dark Mode* menggunakan **Tailwind CSS v4** & **Vite 8**.
  - *Split Hero Section* dengan **Angled 4-Column Infinite Marquee Poster Wall** (mendukung `prefers-reduced-motion` dan pause saat hover/focus).
  - *Smart Search Bar* dengan *live autocomplete* dan navigasi keyboard penuh (`ArrowUp`, `ArrowDown`, `Enter`, `Escape`).
  - *Glassmorphism Detail Modal* menampilkan skor, studio, episode, sinopsis, tautan **Trailer YouTube**, **Anime-Planet**, dan **Samehadaku**.

---

## 🛠️ Tech Stack

- **Backend Web**: [Laravel 13](https://laravel.com) & PHP 8.3+
- **Frontend**: Blade Templating, [Tailwind CSS v4](https://tailwindcss.com), Vite 8, Vanilla JS (ES6 Modules)
- **Machine Learning & Preprocessing**:
  - Python 3.10+ (`ml/requirements.txt`)
  - Pandas, NumPy, SciPy, Scikit-Learn (`TfidfVectorizer` & `cosine_similarity`)
- **Eksternal API & Sumber Luar**:
  - [Jikan API v4](https://jikan.moe/) (Unofficial MyAnimeList API)
  - [Anime-Planet](https://www.anime-planet.com/)
  - [Samehadaku](https://v2.samehadaku.how/)

---

## 📁 Struktur Direktori Penting

```text
├── app/
│   ├── Exceptions/
│   │   ├── AnimeDataUnavailableException.php
│   │   └── JikanUnavailableException.php
│   ├── Http/Controllers/
│   │   ├── AnimeController.php           # Halaman utama, search, browse, random & recommendations
│   │   └── JikanAnimeController.php      # Endpoint pencarian eksternal via Jikan
│   ├── Repositories/
│   │   └── AnimeDataRepository.php       # Akses & caching dataset lokal + pencarian & genre fallback
│   ├── Services/
│   │   └── JikanAnimeService.php         # Integrasi HTTP client Jikan API v4
│   └── Support/
│       └── ExternalUrl.php               # Allowlist validator HTTPS untuk URL eksternal
├── config/
│   ├── anime.php                         # Konfigurasi dataset, cache & allowed hosts
│   └── services.php                      # Konfigurasi timeout, retry & cache Jikan API
├── ml/
│   ├── popular_anime.csv                 # Dataset mentah Kaggle
│   ├── cleaned_anime.csv                 # Dataset bersih hasil preprocessing
│   ├── preprocess.py                     # Pembersihan data, filter NSFW & URL generator
│   ├── build_model.py                    # Multi-feature TF-IDF, Cosine Similarity & franchise deduplication
│   └── requirements.txt                  # Dependensi Python ML
├── resources/
│   ├── css/app.css                       # Styling Tailwind v4 & animasi
│   ├── js/
│   │   ├── app.js                        # Logika UI utama (browse, split search + match, modal)
│   │   └── animatch/
│   │       ├── api-routes.js             # Builder URL API dari named routes
│   │       └── formatters.js             # Sanitasi HTML/URL & fallback cover SVG
│   └── views/welcome.blade.php           # Halaman utama AniMatch
├── routes/
│   ├── web.php                           # Route halaman utama
│   └── api.php                           # Stateless API endpoints (/api/anime/*)
├── storage/app/
│   └── anime_data.json                   # Hasil export model rekomendasi siap pakai
└── tests/
    ├── Feature/                          # PHPUnit feature tests (Controllers, Repository, Service)
    ├── Unit/                             # PHPUnit unit tests (ExternalUrl)
    └── js/                               # Node.js unit tests (api-routes, formatters)
```

---

## 🔌 Daftar Endpoint API (Stateless)

- `GET /api/anime/search?q={query}&limit={1-48}` — Pencarian dataset lokal (default `limit=8` untuk autocomplete, `limit=24` untuk hasil penuh).
- `GET /api/anime/external-search?q={query}` — Pencarian live fallback via Jikan API v4 (rate-limited terpisah).
- `GET /api/anime?genre={genre}&sort={popular|score}&page={n}&per_page={1-24}` — Eksplorasi dataset lokal dengan pagination.
- `GET /api/anime/random` — Memilih 1 anime acak dari dataset lokal.
- `GET /api/anime/{id}/recommendations` — 12 rekomendasi anime lintas-franchise berbasis Cosine Similarity.
- `GET /api/anime/recommendations/by-genres?genres={a,b}&exclude_id={id}&exclude_title={title}` — Fallback rekomendasi berbasis kemiripan genre terhadap seluruh 5.000 dataset lokal.

---

## 🚀 Panduan Instalasi & Menjalankan

### 1. Kloning Repositori
```bash
git clone https://github.com/airinmy13/Sistem-Rekomendasi-Anime.git
cd Sistem-Rekomendasi-Anime
```

### 2. Instalasi Dependensi PHP, Node.js, Database & Environment
```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan anime:import --fresh
npm install
npm run build
```

> Secara default `ANIME_DATA_DRIVER=database` membaca katalog 5.000 anime dan 60.000 rekomendasi dari tabel relasional (`animes`, `genres`, `anime_genre`, `anime_recommendations`) yang kompatibel dengan MySQL/MariaDB maupun SQLite. Ubah ke `ANIME_DATA_DRIVER=json` di `.env` jika ingin mode file JSON tanpa database.

### 3. Preprocessing Data & Bangun Ulang Model ML (Opsional)
Dataset siap pakai (`storage/app/anime_data.json`) sudah tersedia. Jika ingin menjalankan ulang pipeline ML:
```bash
pip install -r ml/requirements.txt
python3 ml/preprocess.py
python3 ml/build_model.py
```

### 4. Jalankan Aplikasi
```bash
php artisan serve
```
Atau jalankan pengembangan lengkap (server + Vite HMR):
```bash
composer run dev
```
Buka browser dan akses: `http://127.0.0.1:8000`

---

## ✅ Pengujian & Verifikasi

Jalankan seluruh rangkaian test (PHPUnit + Node.js tests + build Vite):
```bash
composer verify
```

---

## 📄 Lisensi
Proyek ini dibuat untuk tujuan edukasi dan pengembangan sistem rekomendasi berbasis kecerdasan buatan.
