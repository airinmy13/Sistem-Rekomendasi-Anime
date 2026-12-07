import assert from 'node:assert/strict';
import test from 'node:test';

import {
  createFallbackCover,
  escapeHtml,
  formatScore,
  relevanceLabel,
  safeHttpUrl,
} from '../../resources/js/animatch/formatters.js';

test('createFallbackCover truncates before escaping HTML entities so SVG stays valid', () => {
  const dataUri = createFallbackCover('Kaguya-sama: Love & War <Special>');
  const decodedSvg = decodeURIComponent(dataUri.replace('data:image/svg+xml;charset=UTF-8,', ''));

  assert.match(decodedSvg, /Kaguya-sama: Love &amp;…/);
  assert.doesNotMatch(decodedSvg, /&am[^p]/);
  assert.match(decodedSvg, /Instrument Sans/);
});

test('escapeHtml encodes special characters safely', () => {
  assert.equal(escapeHtml('<script>"alert" & \'xss\'</script>'), '&lt;script&gt;&quot;alert&quot; &amp; &#39;xss&#39;&lt;/script&gt;');
});

test('safeHttpUrl allows http/https and rejects javascript URLs', () => {
  assert.equal(safeHttpUrl('https://cdn.myanimelist.net/a.jpg', 'fallback'), 'https://cdn.myanimelist.net/a.jpg');
  assert.equal(safeHttpUrl('javascript:alert(1)', 'fallback'), 'fallback');
});

test('formatScore formats numeric ratings and handles missing values', () => {
  assert.equal(formatScore(9.3), '9.30');
  assert.equal(formatScore(8), '8.00');
  assert.equal(formatScore(null), 'N/A');
  assert.equal(formatScore(''), 'N/A');
});

test('relevanceLabel prefers matchScore, then genreMatchScore, then dataSource', () => {
  assert.equal(relevanceLabel({ matchScore: 78.6 }), '79% Match');
  assert.equal(relevanceLabel({ genreMatchScore: 66.2 }), '66% Genre');
  assert.equal(relevanceLabel({ dataSource: 'jikan' }), 'Jikan API');
  assert.equal(relevanceLabel({ dataSource: 'local' }), 'Dataset Lokal');
});
