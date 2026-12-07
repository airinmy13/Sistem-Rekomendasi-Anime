/**
 * Parse and serialize URL query state for deep linking and browser history navigation.
 */

const VALID_SORTS = new Set(['score', 'popular', 'newest']);

export function parseUrlState(searchString = '') {
  const params = new URLSearchParams(searchString);
  const query = (params.get('q') || '').trim();
  const refRaw = params.get('ref');
  const animeRaw = params.get('anime');

  if (query !== '') {
    const refId = refRaw && /^\d+$/.test(refRaw) ? Number(refRaw) : null;

    return {
      mode: 'search',
      query,
      refId,
    };
  }

  if (animeRaw && /^\d+$/.test(animeRaw)) {
    return {
      mode: 'anime',
      animeId: Number(animeRaw),
    };
  }

  const genre = (params.get('genre') || 'All').trim() || 'All';
  const type = (params.get('type') || 'All').trim() || 'All';
  const rawSort = (params.get('sort') || 'score').trim();
  const sort = VALID_SORTS.has(rawSort) ? rawSort : 'score';

  return {
    mode: 'browse',
    genre,
    type,
    sort,
  };
}

export function buildUrlQuery(state) {
  const params = new URLSearchParams();

  if (state.mode === 'search' && state.query) {
    params.set('q', String(state.query).trim());

    if (state.refId && Number.isFinite(Number(state.refId))) {
      params.set('ref', String(Number(state.refId)));
    }
  } else if (state.mode === 'anime' && state.animeId && Number.isFinite(Number(state.animeId))) {
    params.set('anime', String(Number(state.animeId)));
  } else {
    if (state.genre && state.genre !== 'All') {
      params.set('genre', state.genre);
    }

    if (state.type && state.type !== 'All') {
      params.set('type', state.type);
    }

    if (state.sort && state.sort !== 'score' && VALID_SORTS.has(state.sort)) {
      params.set('sort', state.sort);
    }
  }

  const serialized = params.toString();

  return serialized ? `?${serialized}` : '';
}
