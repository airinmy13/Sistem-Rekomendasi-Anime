import json
import pathlib
import sys
import unittest

ROOT_DIR = pathlib.Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT_DIR / 'ml'))

import build_model  # noqa: E402


class AnimeDatasetIntegrityTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        dataset_path = ROOT_DIR / 'storage' / 'app' / 'anime_data.json'
        with dataset_path.open('r', encoding='utf-8') as handle:
            cls.dataset = json.load(handle)
        cls.by_id = {item['id']: item for item in cls.dataset}

    def test_dataset_contains_5000_unique_anime_without_erotica(self):
        self.assertEqual(len(self.dataset), 5000)
        self.assertEqual(len(self.by_id), 5000)

        for item in self.dataset:
            genres = [g.lower() for g in item.get('genres', [])]
            self.assertNotIn('erotica', genres, f"Unexpected Erotica genre on ID {item['id']}")
            self.assertNotIn('hentai', genres, f"Unexpected Hentai genre on ID {item['id']}")

    def test_recommendations_have_zero_self_matches_and_descending_scores(self):
        for item in self.dataset:
            recs = item.get('recommendations', [])
            self.assertEqual(len(recs), 12, f"Expected 12 recommendations for ID {item['id']}")

            seen_ids = set()
            prev_match = 101.0
            for rec in recs:
                rec_id = rec['id']
                self.assertNotEqual(rec_id, item['id'], f"Self-recommendation found on ID {item['id']}")
                self.assertIn(rec_id, self.by_id, f"Broken recommendation reference {rec_id} on ID {item['id']}")
                self.assertNotIn(rec_id, seen_ids, f"Duplicate recommendation {rec_id} on ID {item['id']}")
                seen_ids.add(rec_id)

                match_score = float(rec['match'])
                self.assertLessEqual(match_score, prev_match, f"Unsorted recommendations on ID {item['id']}")
                prev_match = match_score

    def test_franchise_deduplication_helpers(self):
        naruto_key = build_model.extract_franchise_key('Naruto')
        naruto_anchor = build_model.extract_anchor_word(naruto_key)
        boruto_key = build_model.extract_franchise_key('Boruto: Naruto Next Generations')

        self.assertTrue(
            build_model.is_same_franchise(
                naruto_key,
                'naruto',
                naruto_anchor,
                boruto_key,
                'boruto naruto next generations',
            )
        )
        self.assertFalse(
            build_model.is_same_franchise(
                naruto_key,
                'naruto',
                naruto_anchor,
                build_model.extract_franchise_key('Hunter x Hunter'),
                'hunter x hunter',
            )
        )


if __name__ == '__main__':
    unittest.main()
