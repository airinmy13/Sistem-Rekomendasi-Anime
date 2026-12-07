import assert from 'node:assert/strict';
import test from 'node:test';

import { buildUrlQuery, parseUrlState } from '../../resources/js/animatch/url-state.js';

test('parseUrlState defaults to browse mode sorted by score', () => {
  assert.deepEqual(parseUrlState(''), {
    mode: 'browse',
    genre: 'All',
    type: 'All',
    sort: 'score',
  });
});

test('parseUrlState reads browse filters and ignores invalid sort values', () => {
  assert.deepEqual(parseUrlState('?genre=Action&type=Movie&sort=newest'), {
    mode: 'browse',
    genre: 'Action',
    type: 'Movie',
    sort: 'newest',
  });

  assert.deepEqual(parseUrlState('?sort=unknown'), {
    mode: 'browse',
    genre: 'All',
    type: 'All',
    sort: 'score',
  });
});

test('parseUrlState reads search query and optional reference anime ID', () => {
  assert.deepEqual(parseUrlState('?q=Naruto&ref=20'), {
    mode: 'search',
    query: 'Naruto',
    refId: 20,
  });

  assert.deepEqual(parseUrlState('?q=aot&ref=invalid'), {
    mode: 'search',
    query: 'aot',
    refId: null,
  });
});

test('parseUrlState reads single anime deep link', () => {
  assert.deepEqual(parseUrlState('?anime=16498'), {
    mode: 'anime',
    animeId: 16498,
  });
});

test('buildUrlQuery omits defaults and serializes active states cleanly', () => {
  assert.equal(buildUrlQuery({ mode: 'browse', genre: 'All', type: 'All', sort: 'score' }), '');
  assert.equal(
    buildUrlQuery({ mode: 'browse', genre: 'Sci-Fi', type: 'TV', sort: 'popular' }),
    '?genre=Sci-Fi&type=TV&sort=popular',
  );
  assert.equal(
    buildUrlQuery({ mode: 'search', query: 'Naruto', refId: 20 }),
    '?q=Naruto&ref=20',
  );
  assert.equal(
    buildUrlQuery({ mode: 'anime', animeId: 16498 }),
    '?anime=16498',
  );
});
