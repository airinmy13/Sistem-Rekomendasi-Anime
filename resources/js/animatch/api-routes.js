/**
 * Build an API URL from server-provided named routes.
 *
 * @param {Record<string, string>} routes
 * @param {string} routeName
 * @param {Record<string, string>|URLSearchParams} query
 * @param {string} baseUrl
 */
export function apiUrl(routes, routeName, query = {}, baseUrl = 'http://localhost') {
  const route = routes[routeName];

  if (typeof route !== 'string' || route === '') {
    throw new Error(`AniMatch API route "${routeName}" is missing.`);
  }

  const url = new URL(route, baseUrl);
  const parameters = query instanceof URLSearchParams ? query : new URLSearchParams(query);
  parameters.forEach((value, key) => url.searchParams.set(key, value));

  return url.href;
}

/**
 * Resolve the recommendation URL template for one anime.
 *
 * @param {Record<string, string>} routes
 * @param {string|number} animeId
 * @param {string} baseUrl
 */
export function recommendationUrl(routes, animeId, baseUrl = 'http://localhost') {
  return apiUrl(routes, 'recommendations', {}, baseUrl)
    .replace('__ANIME_ID__', encodeURIComponent(String(animeId)));
}
