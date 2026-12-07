import assert from 'node:assert/strict';
import test from 'node:test';

import { buildAnimeCardHtml, resolveExternalLinks } from '../../resources/js/animatch/cards.js';

test('resolveExternalLinks uses configured fallback bases when anime URLs are empty', () => {
  const links = resolveExternalLinks(
    { title: 'Steins;Gate: Zero!', image: '', trailer: 'https://www.youtube.com/watch?v=abc' },
    {
      anime_planet_search: 'https://www.anime-planet.com/anime/all',
      samehadaku_search: 'https://custom.streaming.example/',
    },
    'https://animatch.example',
  );

  assert.equal(links.animePlanetUrl, 'https://www.anime-planet.com/anime/all?name=Steins%3BGate%3A%20Zero!');
  assert.equal(links.samehadakuUrl, 'https://custom.streaming.example/?s=Steins%3BGate%20Zero');
  assert.equal(links.trailerUrl, 'https://www.youtube.com/watch?v=abc');
});

test('buildAnimeCardHtml escapes untrusted titles and renders active reference highlight without emojis', () => {
  const html = buildAnimeCardHtml(
    {
      id: 20,
      title: 'Naruto <script>alert(1)</script>',
      score: 8.01,
      studio: 'Pierrot',
      type: 'TV',
      year: 2002,
      genres: ['Action', 'Adventure'],
      image: 'https://cdn.myanimelist.net/images/anime/13/17405l.jpg',
    },
    0,
    { showMatchAction: true, isActiveReference: true },
  );

  assert.doesNotMatch(html, /<script>/);
  assert.match(html, /Acuan Match/);
  assert.match(html, /data-match-index="0"/);
  assert.doesNotMatch(html, /[\u{1F300}-\u{1FAFF}\u2600-\u27BF]/u);
});
