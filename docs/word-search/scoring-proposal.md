# Word Search — speed scoring proposal (not built)

Status: suggested on 2026-12-06 and waiting for the owner's decision. The live score is still "1 point per word found".

## Option A (recommended): faster finds earn more

| Part | Rule | Range |
|---|---|---|
| Word points | 100 for each word found | Main part |
| Speed bonus | For each word: 50 − 2 × (seconds since the previous find), never below 0 | 0–50 per word |
| Finish bonus | Only if every word is found: remaining seconds ÷ 2 | 0–600 (20-min limit) |

**Example:** 10 words, one about every 20 s, finished at 3:20.
- Word points: 1,000
- Speed bonus: 10 × (50 − 40) = 100
- Finish bonus: 1,000 s ÷ 2 = 500
- **Total: 1,600**

A slower player who finds the same 10 words at 12:00 gets 1,000 + 0 + 240 = **1,240**.

**Why:**
- More words always beats more speed: the most a word's speed bonus can add is 50, half of one word's 100.
- Speed counts on every find, not just at the end.
- Ties are already ranked by shorter duration (`RoundRanker`).

## Option B (simpler)

Points = 100 per word + remaining seconds at the moment the last word was found.

## Notes for implementing

- **Client:** compute the score in `resources/games/word-search/index.js`. Each move already carries `t`, the ms since start.
- **Server:** `WordSearchVerifier::verify()` must recompute the same score from the move `t` values and use it in place of the claimed score.
  - Flag if the claimed score is higher.
  - Check that `t` values are non-decreasing and within `duration_ms`.
  - Keep the `MIN_MS_PER_WORD` sanity check.
- The time limit comes from `games.config.time_limit` (1200 s).
- Make sure the game's score sort order is descending.
- Add Pest tests: a genuine score, an inflated score, and `t` values out of order or beyond the duration.
