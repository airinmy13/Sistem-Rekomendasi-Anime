import json
import os
import time
from collections import Counter

import numpy as np
import pandas as pd
from scipy.sparse import csr_matrix, hstack
from sklearn.decomposition import TruncatedSVD
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.metrics.pairwise import cosine_similarity, euclidean_distances
from sklearn.preprocessing import MultiLabelBinarizer, normalize

from build_model import (
    NON_CONTENT_GENRES,
    RECAP_PATTERN,
    build_feature_matrices,
    extract_anchor_word,
    extract_franchise_key,
    is_same_franchise,
    normalize_token,
)

TOP_K_EVAL = 12
TOP_K_COMPARE = 8


def build_synopsis_matrix(df: pd.DataFrame) -> csr_matrix:
    vec = TfidfVectorizer(
        stop_words='english',
        ngram_range=(1, 2),
        sublinear_tf=True,
        min_df=2,
        max_features=12000,
    )
    return normalize(vec.fit_transform(df['synopsis'].fillna('').astype(str)), norm='l2').tocsr()


def build_binary_genre_matrix(df: pd.DataFrame) -> tuple[np.ndarray, list[set[str]]]:
    genre_sets: list[set[str]] = []
    for raw in df['genres']:
        tokens = {
            normalize_token(g)
            for g in str(raw).split(',')
            if normalize_token(g) and normalize_token(g) not in NON_CONTENT_GENRES
        }
        genre_sets.append(tokens)

    mlb = MultiLabelBinarizer()
    matrix = mlb.fit_transform(genre_sets).astype(np.float32)
    return matrix, genre_sets


def jaccard_similarity_matrix(binary_matrix: np.ndarray) -> np.ndarray:
    intersection = binary_matrix @ binary_matrix.T
    row_sums = binary_matrix.sum(axis=1)
    union = row_sums[:, None] + row_sums[None, :] - intersection
    with np.errstate(divide='ignore', invalid='ignore'):
        sim = np.where(union > 0, intersection / union, 0.0)
    return sim.astype(np.float32)


def top_k_raw(sim_matrix: np.ndarray, scores: np.ndarray, k: int) -> tuple[np.ndarray, np.ndarray]:
    """Select Top-K neighbors excluding self (raw algorithm output without franchise dedup)."""
    n = sim_matrix.shape[0]
    top_indices = np.empty((n, k), dtype=np.int32)
    top_scores = np.empty((n, k), dtype=np.float32)

    for idx in range(n):
        row = sim_matrix[idx]
        cand = np.argpartition(row, -(k + 4))[-(k + 4):]
        cand = [int(c) for c in cand if int(c) != idx]
        cand.sort(key=lambda c: (float(row[c]), float(scores[c])), reverse=True)
        chosen = cand[:k]
        top_indices[idx] = chosen
        top_scores[idx] = [max(0.0, float(row[c])) for c in chosen]

    return top_indices, top_scores


def top_k_deduplicated(
    sim_matrix: np.ndarray,
    scores: list[float],
    types: list[str],
    norm_titles: list[str],
    franchise_keys: list[str],
    franchise_anchors: list[str],
    recap_flags: list[bool],
    k: int,
) -> tuple[np.ndarray, np.ndarray]:
    """Select Top-K using AniMatch's quality-aware re-ranking & franchise deduplication."""
    n = sim_matrix.shape[0]
    top_indices = np.empty((n, k), dtype=np.int32)
    top_scores = np.empty((n, k), dtype=np.float32)

    for idx in range(n):
        row = sim_matrix[idx]
        pool = np.argpartition(row, -120)[-120:]
        ranked = sorted(
            (int(c) for c in pool if int(c) != idx),
            key=lambda c: (
                float(row[c]) * 0.90
                + (scores[c] / 10.0) * 0.10
                - (0.04 if types[c] in {'Special', 'TV Special'} else 0.0)
            ),
            reverse=True,
        )

        chosen: list[tuple[int, float]] = []
        seen_franchises: list[tuple[str, str, str]] = []
        s_key = franchise_keys[idx]
        s_norm = norm_titles[idx]
        s_anchor = franchise_anchors[idx]

        for c in ranked:
            if row[c] <= 0 or recap_flags[c]:
                continue
            c_key = franchise_keys[c]
            c_norm = norm_titles[c]
            c_anchor = franchise_anchors[c]

            if is_same_franchise(s_key, s_norm, s_anchor, c_key, c_norm):
                continue
            if any(is_same_franchise(sk, sn, sa, c_key, c_norm) for sk, sn, sa in seen_franchises):
                continue

            seen_franchises.append((c_key, c_norm, c_anchor))
            chosen.append((c, float(row[c])))
            if len(chosen) == k:
                break

        if len(chosen) < k:
            existing = {c for c, _ in chosen}
            for c in ranked:
                if c in existing:
                    continue
                existing.add(c)
                chosen.append((c, max(0.0, float(row[c]))))
                if len(chosen) == k:
                    break

        chosen.sort(key=lambda pair: pair[1], reverse=True)
        top_indices[idx] = [c for c, _ in chosen]
        top_scores[idx] = [s for _, s in chosen]

    return top_indices, top_scores


def evaluate_predictions(
    top_indices: np.ndarray,
    top_scores: np.ndarray,
    genre_sets: list[set[str]],
    synopsis_matrix: csr_matrix,
    combined_norm: csr_matrix,
    scores: np.ndarray,
    norm_titles: list[str],
    franchise_keys: list[str],
    franchise_anchors: list[str],
) -> dict[str, float]:
    n, k = top_indices.shape
    genre_jaccards: list[float] = []
    synopsis_sims: list[float] = []
    ild_values: list[float] = []
    same_franchise_hits = 0
    unique_recommended: set[int] = set()

    # Sample 1,000 evenly spaced anime for fast exact pairwise ILD & synopsis coherence
    # while computing coverage, genre relevance, rating quality, and franchise rate on ALL 5,000.
    sample_step = max(1, n // 1000)
    sample_indices = set(range(0, n, sample_step))

    for idx in range(n):
        recs = top_indices[idx]
        src_genres = genre_sets[idx]
        s_key = franchise_keys[idx]
        s_norm = norm_titles[idx]
        s_anchor = franchise_anchors[idx]

        for r in recs:
            r_int = int(r)
            unique_recommended.add(r_int)
            rec_genres = genre_sets[r_int]
            union_len = len(src_genres | rec_genres)
            genre_jaccards.append((len(src_genres & rec_genres) / union_len) if union_len > 0 else 0.0)

            if is_same_franchise(s_key, s_norm, s_anchor, franchise_keys[r_int], norm_titles[r_int]):
                same_franchise_hits += 1

        if idx in sample_indices:
            syn_dot = (synopsis_matrix[idx] @ synopsis_matrix[recs].T).toarray().ravel()
            synopsis_sims.append(float(np.mean(syn_dot)))

            rec_vecs = combined_norm[recs]
            pair_sim = (rec_vecs @ rec_vecs.T).toarray()
            tri_upper = pair_sim[np.triu_indices(k, k=1)]
            ild_values.append(float(1.0 - np.mean(tri_upper)))

    rec_rating_mean = float(np.mean(scores[top_indices]))
    avg_match = float(np.mean(top_scores) * 100.0)

    return {
        'avg_genre_precision': round(float(np.mean(genre_jaccards) * 100.0), 2),
        'avg_synopsis_coherence': round(float(np.mean(synopsis_sims) * 100.0), 2),
        'catalog_coverage': round((len(unique_recommended) / n) * 100.0, 2),
        'intra_list_diversity': round(float(np.mean(ild_values) * 100.0), 2),
        'avg_score_quality': round(rec_rating_mean, 2),
        'same_franchise_rate': round((same_franchise_hits / (n * k)) * 100.0, 2),
        'avg_match_score': round(avg_match, 2),
    }


def build_eda_profile(df: pd.DataFrame) -> dict:
    genre_counter: Counter[str] = Counter()
    for raw in df['genres']:
        for g in str(raw).split(','):
            label = g.strip()
            if label:
                genre_counter[label] += 1

    type_counter = df['type'].fillna('Unknown').value_counts().to_dict()

    bins = [0, 5.5, 6.5, 7.0, 7.5, 8.0, 8.5, 10.0]
    labels = ['< 5.5', '5.5 - 6.5', '6.5 - 7.0', '7.0 - 7.5', '7.5 - 8.0', '8.0 - 8.5', '8.5+']
    binned = pd.cut(df['score'], bins=bins, labels=labels, include_lowest=True)
    score_hist = {label: int((binned == label).sum()) for label in labels}

    decades: Counter[str] = Counter()
    for yr in df['year'].dropna().astype(int):
        if yr < 1990:
            decades['< 1990'] += 1
        elif yr < 2000:
            decades['1990-an'] += 1
        elif yr < 2010:
            decades['2000-an'] += 1
        elif yr < 2020:
            decades['2010-an'] += 1
        else:
            decades['2020+'] += 1

    decade_order = ['< 1990', '1990-an', '2000-an', '2010-an', '2020+']

    return {
        'total_anime': int(len(df)),
        'avg_score': round(float(df['score'].mean()), 2),
        'median_score': round(float(df['score'].median()), 2),
        'unique_genres': int(len(genre_counter)),
        'unique_studios': int(df['studios'].replace('Unknown', np.nan).dropna().nunique()),
        'top_genres': [{'name': name, 'count': int(count)} for name, count in genre_counter.most_common(12)],
        'type_distribution': [{'name': str(k), 'count': int(v)} for k, v in type_counter.items()],
        'score_distribution': [{'bucket': label, 'count': score_hist[label]} for label in labels],
        'era_distribution': [{'era': era, 'count': int(decades.get(era, 0))} for era in decade_order],
    }


def main() -> None:
    base_dir = os.path.dirname(os.path.abspath(__file__))
    cleaned_csv = os.path.join(base_dir, 'cleaned_anime.csv')

    print('1. Membaca dataset bersih (Top 5.000 anime)...')
    df = pd.read_csv(cleaned_csv)
    df = df.dropna(subset=['score', 'genres', 'name']).copy()
    df['scored_by'] = df['scored_by'].fillna(0)
    df = df.sort_values(by='scored_by', ascending=False).head(5000).reset_index(drop=True)

    for col in ['studios', 'type', 'synopsis', 'trailer', 'rating']:
        df[col] = df[col].fillna('')
    df['episodes'] = df['episodes'].fillna(0).astype(int)

    ids = df['id'].astype(int).tolist()
    scores_list = df['score'].astype(float).tolist()
    scores_arr = np.array(scores_list, dtype=np.float32)
    types = df['type'].astype(str).tolist()
    titles = df['name'].astype(str).tolist()
    norm_titles = [' '.join(''.join(ch if ch.isalnum() else ' ' for ch in t.lower()).split()) for t in titles]
    franchise_keys = [extract_franchise_key(t) for t in titles]
    franchise_anchors = [extract_anchor_word(k) for k in franchise_keys]
    recap_flags = [bool(RECAP_PATTERN.search(t)) for t in titles]

    synopsis_matrix = build_synopsis_matrix(df)
    binary_genres, genre_sets = build_binary_genre_matrix(df)

    # ---------- Algorithm 1: Multi-Feature TF-IDF + Cosine Similarity (AniMatch) ----------
    print('2. Mengevaluasi Algoritma 1: Multi-Feature TF-IDF + Cosine Similarity (AniMatch)...')
    t0 = time.perf_counter()
    combined_matrix = build_feature_matrices(df)
    combined_norm = normalize(combined_matrix, norm='l2').tocsr()
    cos_sim = cosine_similarity(combined_matrix, combined_matrix).astype(np.float32)
    np.fill_diagonal(cos_sim, -1.0)
    cos_idx, cos_scores = top_k_deduplicated(
        cos_sim, scores_list, types, norm_titles, franchise_keys, franchise_anchors, recap_flags, TOP_K_EVAL
    )
    t_cos = time.perf_counter() - t0
    cos_metrics = evaluate_predictions(
        cos_idx, cos_scores, genre_sets, synopsis_matrix, combined_norm, scores_arr,
        norm_titles, franchise_keys, franchise_anchors,
    )
    cos_metrics['compute_time_seconds'] = round(t_cos, 2)
    cos_metrics['feature_dimensions'] = int(combined_matrix.shape[1])

    # ---------- Algorithm 2: K-Nearest Neighbors (Euclidean Distance on TF-IDF) ----------
    print('3. Mengevaluasi Algoritma 2: KNN (Euclidean Distance L2 pada TF-IDF)...')
    t0 = time.perf_counter()
    # Using L2 Euclidean distance directly on normalized TF-IDF vectors, converted to similarity 1/(1+d)
    euc_dist = euclidean_distances(combined_norm, combined_norm).astype(np.float32)
    knn_sim = (1.0 / (1.0 + euc_dist)).astype(np.float32)
    np.fill_diagonal(knn_sim, -1.0)
    knn_idx, knn_scores = top_k_raw(knn_sim, scores_arr, TOP_K_EVAL)
    t_knn = time.perf_counter() - t0
    knn_metrics = evaluate_predictions(
        knn_idx, knn_scores, genre_sets, synopsis_matrix, combined_norm, scores_arr,
        norm_titles, franchise_keys, franchise_anchors,
    )
    knn_metrics['compute_time_seconds'] = round(t_knn, 2)
    knn_metrics['feature_dimensions'] = int(combined_norm.shape[1])

    # ---------- Algorithm 3: Latent Semantic Analysis (TruncatedSVD 100D + Cosine) ----------
    print('4. Mengevaluasi Algoritma 3: LSA (TruncatedSVD 100 Komponen + Cosine Similarity)...')
    t0 = time.perf_counter()
    svd = TruncatedSVD(n_components=100, random_state=42)
    lsa_embeddings = normalize(svd.fit_transform(combined_matrix), norm='l2').astype(np.float32)
    explained_variance_pct = round(float(svd.explained_variance_ratio_.sum() * 100.0), 2)
    lsa_sim = (lsa_embeddings @ lsa_embeddings.T).astype(np.float32)
    np.fill_diagonal(lsa_sim, -1.0)
    lsa_idx, lsa_scores = top_k_raw(lsa_sim, scores_arr, TOP_K_EVAL)
    t_lsa = time.perf_counter() - t0
    lsa_metrics = evaluate_predictions(
        lsa_idx, lsa_scores, genre_sets, synopsis_matrix, combined_norm, scores_arr,
        norm_titles, franchise_keys, franchise_anchors,
    )
    lsa_metrics['compute_time_seconds'] = round(t_lsa, 2)
    lsa_metrics['feature_dimensions'] = 100
    lsa_metrics['explained_variance_pct'] = explained_variance_pct

    # ---------- Algorithm 4: Jaccard Similarity (Genre-Only Baseline) ----------
    print('5. Mengevaluasi Algoritma 4: Jaccard Similarity (Genre-Only Baseline)...')
    t0 = time.perf_counter()
    jac_sim = jaccard_similarity_matrix(binary_genres)
    np.fill_diagonal(jac_sim, -1.0)
    jac_idx, jac_scores = top_k_raw(jac_sim, scores_arr, TOP_K_EVAL)
    t_jac = time.perf_counter() - t0
    jac_metrics = evaluate_predictions(
        jac_idx, jac_scores, genre_sets, synopsis_matrix, combined_norm, scores_arr,
        norm_titles, franchise_keys, franchise_anchors,
    )
    jac_metrics['compute_time_seconds'] = round(t_jac, 2)
    jac_metrics['feature_dimensions'] = int(binary_genres.shape[1])

    benchmark_report = {
        'generated_at': time.strftime('%Y-%m-%d %H:%M:%S'),
        'evaluation_k': TOP_K_EVAL,
        'comparison_k': TOP_K_COMPARE,
        'eda': build_eda_profile(df),
        'algorithms': [
            {
                'key': 'tfidf_cosine',
                'name': 'Multi-Feature TF-IDF + Cosine',
                'short_name': 'TF-IDF + Cosine',
                'role': 'Model Utama AniMatch',
                'paradigm': 'Content-Based Filtering + Franchise Deduplication',
                'description': 'Menggabungkan vektor TF-IDF terpisah untuk Genre (52%), Sinopsis n-gram 1-2 (36%), dan Metadata Studio/Tipe/Rating (12%) dengan Cosine Similarity, re-ranking kualitas, serta deduplikasi franchise.',
                'formula': 'cos(A, B) = (A · B) / (||A|| ||B||)',
                'metrics': cos_metrics,
            },
            {
                'key': 'knn_euclidean',
                'name': 'KNN (Euclidean Distance L2)',
                'short_name': 'KNN Euclidean',
                'role': 'Pembanding Berbasis Jarak',
                'paradigm': 'Instance-Based Learning (L2 Distance)',
                'description': 'Mencari tetangga terdekat berbasis jarak Euclidean pada ruang fitur TF-IDF penuh tanpa deduplikasi franchise, mengonversi jarak menjadi skor kemiripan 1 / (1 + d).',
                'formula': 'sim(A, B) = 1 / (1 + ||A - B||_2)',
                'metrics': knn_metrics,
            },
            {
                'key': 'lsa_svd',
                'name': 'LSA (TruncatedSVD 100D)',
                'short_name': 'LSA (SVD 100D)',
                'role': 'Reduksi Dimensi Laten',
                'paradigm': 'Matrix Factorization / Latent Semantic Analysis',
                'description': f'Mereduksi {combined_matrix.shape[1]:,} fitur TF-IDF menjadi 100 topik laten melalui Singular Value Decomposition (menjelaskan {explained_variance_pct}% varians) untuk menangkap hubungan semantik implisit.',
                'formula': 'X ≈ U_k Σ_k V_k^T ; cos(u_i, u_j)',
                'metrics': lsa_metrics,
            },
            {
                'key': 'jaccard_genre',
                'name': 'Jaccard Similarity (Genre)',
                'short_name': 'Jaccard Genre',
                'role': 'Baseline Fallback',
                'paradigm': 'Set-Based Similarity (Genre Only)',
                'description': 'Menghitung irisan himpunan genre biner antar anime tanpa teks sinopsis atau studio, diurutkan dengan tie-breaker rating MAL. Berfungsi sebagai baseline & fallback untuk anime Jikan API.',
                'formula': 'J(A, B) = |G_A ∩ G_B| / |G_A ∪ G_B|',
                'metrics': jac_metrics,
            },
        ],
    }

    output_dir = os.path.abspath(os.path.join(base_dir, '..', 'storage', 'app'))
    os.makedirs(output_dir, exist_ok=True)

    report_path = os.path.join(output_dir, 'datamining_benchmark.json')
    with open(report_path, 'w', encoding='utf-8') as f:
        json.dump(benchmark_report, f, ensure_ascii=False, indent=2)

    print('6. Menyimpan Top-8 hasil pembanding per anime untuk 3 algoritma pembanding...')
    comparison_payload: dict[str, dict[str, list[dict]]] = {
        'knn_euclidean': {},
        'lsa_svd': {},
        'jaccard_genre': {},
    }

    for algo_key, idx_mat, score_mat in [
        ('knn_euclidean', knn_idx, knn_scores),
        ('lsa_svd', lsa_idx, lsa_scores),
        ('jaccard_genre', jac_idx, jac_scores),
    ]:
        algo_map = comparison_payload[algo_key]
        for row_i, source_id in enumerate(ids):
            algo_map[str(source_id)] = [
                {
                    'id': ids[int(idx_mat[row_i, pos])],
                    'match': round(float(score_mat[row_i, pos]) * 100.0, 1),
                }
                for pos in range(TOP_K_COMPARE)
            ]

    comp_path = os.path.join(output_dir, 'algorithm_recommendations.json')
    with open(comp_path, 'w', encoding='utf-8') as f:
        json.dump(comparison_payload, f, ensure_ascii=False)

    print(f'\nSelesai! Laporan disimpan di:\n- {report_path}\n- {comp_path}\n')
    for algo in benchmark_report['algorithms']:
        m = algo['metrics']
        print(
            f"[{algo['short_name']:16s}] "
            f"Genre: {m['avg_genre_precision']:5.2f}% | "
            f"Synopsis: {m['avg_synopsis_coherence']:5.2f}% | "
            f"Coverage: {m['catalog_coverage']:5.2f}% | "
            f"ILD: {m['intra_list_diversity']:5.2f}% | "
            f"Rating: {m['avg_score_quality']:4.2f} | "
            f"FranchiseDup: {m['same_franchise_rate']:5.2f}% | "
            f"Time: {m['compute_time_seconds']:5.2f}s"
        )


if __name__ == '__main__':
    main()
