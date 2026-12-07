import assert from 'node:assert/strict';
import test from 'node:test';

import { apiUrl, recommendationUrl } from '../../resources/js/animatch/api-routes.js';

const routes = {
  search: '/api/anime/search',
  recommendations: '/api/anime/__ANIME_ID__/recommendations',
};

test('apiUrl resolves a relative named route and safely encodes its query', () => {
  const url = apiUrl(
    routes,
    'search',
    { q: 'Steins;Gate & More' },
    'https://animatch.example/app',
  );

  assert.equal(url, 'https://animatch.example/api/anime/search?q=Steins%3BGate+%26+More');
});

test('apiUrl accepts URLSearchParams without dropping existing parameters', () => {
  const url = apiUrl(
    { browse: '/api/anime?sort=score' },
    'browse',
    new URLSearchParams({ genre: 'Slice of Life', page: '2' }),
    'https://animatch.example',
  );

  assert.equal(
    url,
    'https://animatch.example/api/anime?sort=score&genre=Slice+of+Life&page=2',
  );
});

test('recommendationUrl replaces and encodes the anime identifier', () => {
  const url = recommendationUrl(routes, '12/3', 'https://animatch.example');

  assert.equal(url, 'https://animatch.example/api/anime/12%2F3/recommendations');
});

test('apiUrl rejects a missing named route', () => {
  assert.throws(
    () => apiUrl(routes, 'random', {}, 'https://animatch.example'),
    /AniMatch API route "random" is missing/,
  );
});
