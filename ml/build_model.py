import json
import os
import re
import urllib.parse

import numpy as np
import pandas as pd
from scipy.sparse import hstack
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.metrics.pairwise import cosine_similarity
from sklearn.preprocessing import normalize

GENERIC_WORDS = {
    'the', 'and', 'for', 'with', 'from', 'into', 'that', 'this', 'your',
    'world', 'story', 'stories', 'life', 'love', 'time', 'girl', 'girls',
    'boy', 'boys', 'high', 'school', 'movie', 'season', 'part', 'special',
    'final', 'episode', 'episodes', 'chronicle', 'mini', 'anime', 'zero',
    'another', 'days', 'night', 'king', 'hero', 'magic', 'legend', 'quest',
    'dark', 'blue', 'black', 'white', 'red', 'new', 'super', 'ultra',
}

RECAP_PATTERN = re.compile(
    r'\b(recap|recaps|summary|digest|mini anime|picture drama|preview|omnibus)\b',
    re.IGNORECASE,
)


def normalize_token(value: str) -> str:
    """Convert a label such as 'Slice of Life' into one stable token."""
    cleaned = re.sub(r'[^a-z0-9]+', '_', str(value).lower()).strip('_')
    return cleaned


def encode_samehadaku_url(name: str) -> str:
    clean_query = re.sub(r'[:!?"]', '', str(name)).strip()
    return f'https://v2.samehadaku.how/?s={urllib.parse.quote_plus(clean_query)}'


def encode_anime_planet_url(name: str) -> str:
    return f'https://www.anime-planet.com/anime/all?name={urllib.parse.quote_plus(str(name).strip())}'


def extract_franchise_key(title: str) -> str:
    """Derive a base franchise identifier from an anime title for deduplication."""
    text = str(title).lower().strip()
    # Strip subtitle after colon/dash separators when the prefix is meaningful.
    prefix = re.split(r'\s*[:\-–—]\s*', text, maxsplit=1)[0].strip()
    base = prefix if len(prefix) >= 4 else text

    # Remove common sequel, movie, OVA, and format suffixes.
    base = re.sub(
        r'\b(\d+(st|nd|rd|th)\s+season|season\s+\d+|final\s+season|part\s+\d+'
        r'|the\s+movie.*|movie\s*\d*|film\s+.*|ova|ona|specials?|tv\s+special'
        r'|shippuden|next\s+generations|brotherhood|recap|recaps|mini\s+anime'
        r'|junior\s+high|chronicle|reflections|ii|iii|iv|v|\d+)\b',
        ' ',
        base,
    )
    base = re.sub(r'[^a-z0-9\s]', ' ', base)
    base = re.sub(r'\s+', ' ', base).strip()
    return base


def extract_anchor_word(franchise_key: str) -> str:
    """Return a distinctive single anchor token for franchises like Naruto/Boruto."""
    tokens = [
        token for token in franchise_key.split()
        if len(token) >= 5 and token not in GENERIC_WORDS
    ]
    return tokens[0] if len(tokens) == 1 else ''


def is_same_franchise(
    source_key: str,
    source_norm: str,
    source_anchor: str,
    candidate_key: str,
    candidate_norm: str,
) -> bool:
    if not source_key or not candidate_key:
        return False

    if source_key == candidate_key:
        return True

    if len(source_key) >= 5 and (
        candidate_norm.startswith(source_key + ' ')
        or f' {source_key} ' in f' {candidate_norm} '
    ):
        return True

    if len(candidate_key) >= 5 and (
        source_norm.startswith(candidate_key + ' ')
        or f' {candidate_key} ' in f' {source_norm} '
    ):
        return True

    if source_anchor and f' {source_anchor} ' in f' {candidate_norm} ':
        return True

    return False


NON_CONTENT_GENRES = {'award_winning'}


def build_feature_matrices(df: pd.DataFrame):
    """Build weighted multi-feature sparse matrix (Genres + Synopsis + Studio/Type/Rating)."""
    genre_docs = df['genres'].apply(
        lambda raw: ' '.join(
            f'genre_{normalize_token(g)}'
            for g in str(raw).split(',')
            if normalize_token(g) and normalize_token(g) not in NON_CONTENT_GENRES
        )
    )
    meta_docs = df.apply(
        lambda row: ' '.join(
            token
            for token in [
                *[
                    f'studio_{normalize_token(s)}'
                    for s in str(row['studios']).split(',')
                    if normalize_token(s) and normalize_token(s) != 'unknown'
                ],
                f'type_{normalize_token(row["type"])}' if normalize_token(row['type']) else '',
                f'rating_{normalize_token(row["rating"])}'
                if normalize_token(row['rating']) and normalize_token(row['rating']) != 'unknown'
                else '',
            ]
            if token
        ),
        axis=1,
    )
    synopsis_docs = df['synopsis'].fillna('').astype(str)

    genre_vec = TfidfVectorizer(token_pattern=r'\S+', lowercase=False)
    synopsis_vec = TfidfVectorizer(
        stop_words='english',
        ngram_range=(1, 2),
        sublinear_tf=True,
        min_df=2,
        max_features=12000,
    )
    meta_vec = TfidfVectorizer(token_pattern=r'\S+', lowercase=False)

    genre_matrix = normalize(genre_vec.fit_transform(genre_docs), norm='l2')
    synopsis_matrix = normalize(synopsis_vec.fit_transform(synopsis_docs), norm='l2')
    meta_matrix = normalize(meta_vec.fit_transform(meta_docs), norm='l2')

    # Weights emphasize genre alignment & story atmosphere while keeping studio/type secondary.
    combined_matrix = hstack([
        genre_matrix * 0.52,
        synopsis_matrix * 0.36,
        meta_matrix * 0.12,
    ]).tocsr()

    return combined_matrix


def main() -> None:
    base_dir = os.path.dirname(os.path.abspath(__file__))
    cleaned_csv_path = os.path.join(base_dir, 'cleaned_anime.csv')
    raw_csv_path = os.path.join(base_dir, 'popular_anime.csv')

    csv_path = cleaned_csv_path if os.path.exists(cleaned_csv_path) else raw_csv_path

    if not os.path.exists(csv_path):
        raise FileNotFoundError(
            f"File dataset tidak ditemukan di: {csv_path}\n"
            "Jalankan preprocess.py terlebih dahulu atau sediakan popular_anime.csv di folder 'ml'."
        )

    print(f'Membaca dataset dari: {os.path.basename(csv_path)}...')
    df = pd.read_csv(csv_path)

    # Ambil Top 5.000 anime berdasarkan jumlah penilai
    df = df.dropna(subset=['score', 'genres', 'name']).copy()
    df['scored_by'] = df['scored_by'].fillna(0)
    df = df.sort_values(by='scored_by', ascending=False).head(5000).reset_index(drop=True)

    for col in ['studios', 'type', 'synopsis', 'trailer', 'rating']:
        df[col] = df[col].fillna('')
    df['episodes'] = df['episodes'].fillna(0).astype(int)

    print('Menghitung kemiripan Multi-Feature TF-IDF & Cosine Similarity...')
    combined_matrix = build_feature_matrices(df)
    cosine_sim = cosine_similarity(combined_matrix, combined_matrix)
    np.fill_diagonal(cosine_sim, -1.0)

    titles = df['name'].astype(str).tolist()
    norm_titles = [re.sub(r'[^a-z0-9\s]', ' ', t.lower()) for t in titles]
    norm_titles = [re.sub(r'\s+', ' ', t).strip() for t in norm_titles]
    franchise_keys = [extract_franchise_key(t) for t in titles]
    franchise_anchors = [extract_anchor_word(k) for k in franchise_keys]
    recap_flags = [bool(RECAP_PATTERN.search(t)) for t in titles]
    scores = df['score'].astype(float).tolist()
    ids = df['id'].astype(int).tolist()
    types = df['type'].astype(str).tolist()

    print('Menyusun 12 rekomendasi lintas-franchise terbaik untuk setiap anime...')
    anime_list = []
    for idx, row in df.iterrows():
        sim_row = cosine_sim[idx]
        # Ambil top 120 kandidat mentah lebih dulu agar efisien saat menyaring franchise/recap.
        top_candidate_indices = np.argpartition(sim_row, -120)[-120:]
        ranked_candidates = sorted(
            top_candidate_indices,
            key=lambda cand_idx: (
                float(sim_row[cand_idx]) * 0.90
                + (scores[cand_idx] / 10.0) * 0.10
                - (0.04 if types[cand_idx] in {'Special', 'TV Special'} else 0.0)
            ),
            reverse=True,
        )

        recommendations = []
        seen_franchise_keys: list[tuple[str, str, str]] = []
        source_key = franchise_keys[idx]
        source_norm = norm_titles[idx]
        source_anchor = franchise_anchors[idx]

        for cand_idx in ranked_candidates:
            cand_idx = int(cand_idx)
            if cand_idx == idx or sim_row[cand_idx] <= 0:
                continue

            if recap_flags[cand_idx]:
                continue

            cand_key = franchise_keys[cand_idx]
            cand_norm = norm_titles[cand_idx]
            cand_anchor = franchise_anchors[cand_idx]

            if is_same_franchise(source_key, source_norm, source_anchor, cand_key, cand_norm):
                continue

            if any(
                is_same_franchise(seen_key, seen_norm, seen_anchor, cand_key, cand_norm)
                for seen_key, seen_norm, seen_anchor in seen_franchise_keys
            ):
                continue

            seen_franchise_keys.append((cand_key, cand_norm, cand_anchor))
            recommendations.append({
                'id': ids[cand_idx],
                'match': round(float(sim_row[cand_idx]) * 100, 1),
            })

            if len(recommendations) == 12:
                break

        # Fallback jika kandidat terdeduplikasi < 12 (sangat jarang terjadi)
        if len(recommendations) < 12:
            existing_ids = {rec['id'] for rec in recommendations}
            for cand_idx in ranked_candidates:
                cand_idx = int(cand_idx)
                if cand_idx == idx or ids[cand_idx] in existing_ids:
                    continue
                existing_ids.add(ids[cand_idx])
                recommendations.append({
                    'id': ids[cand_idx],
                    'match': round(max(0.0, float(sim_row[cand_idx])) * 100, 1),
                })
                if len(recommendations) == 12:
                    break

        recommendations.sort(key=lambda rec: rec['match'], reverse=True)

        samehadaku_url = row.get('samehadaku_url')
        if pd.isna(samehadaku_url) or not str(samehadaku_url).strip():
            samehadaku_url = encode_samehadaku_url(row['name'])

        anime_planet_url = row.get('anime_planet_url')
        if pd.isna(anime_planet_url) or not str(anime_planet_url).strip():
            anime_planet_url = encode_anime_planet_url(row['name'])

        anime_list.append({
            'id': int(row['id']),
            'title': row['name'],
            'name': row['name'],
            'year': int(row['year']) if 'year' in row and pd.notna(row['year']) else None,
            'genres': [g.strip() for g in str(row['genres']).split(',') if g.strip()],
            'type': row['type'],
            'episodes': f"{int(row['episodes'])} Episode" if int(row['episodes']) > 0 else 'Movie / Special',
            'score': round(float(row['score']), 2),
            'studio': row['studios'] if row['studios'] != 'Unknown' else 'Studio Jepang',
            'studios': row['studios'],
            'image': row['image'],
            'trailer': row.get('trailer', ''),
            'synopsis': row['synopsis'],
            'samehadaku_url': samehadaku_url,
            'anime_planet_url': anime_planet_url,
            'slug': row.get('slug', ''),
            'recommendations': recommendations,
        })

    output_dir = os.path.abspath(os.path.join(base_dir, '..', 'storage', 'app'))
    os.makedirs(output_dir, exist_ok=True)
    output_path = os.path.join(output_dir, 'anime_data.json')

    with open(output_path, 'w', encoding='utf-8') as f:
        json.dump(anime_list, f, ensure_ascii=False)

    print(f'Selesai! Berhasil memproses {len(anime_list)} anime ke:\n{output_path}')


if __name__ == '__main__':
    main()
