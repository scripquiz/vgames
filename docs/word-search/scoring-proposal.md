# Word Search — speed scoring (Option A, built)

Status: the owner chose Option A on 2026-12-07, and it was built the same day with the time limit cut from 20 minutes to 5 (`games.config.time_limit` = 300 s). This replaces the old "1 point per word found".

## Option A: faster finds earn more

| Part | Rule | Range |
|---|---|---|
| Word points | 50 for each word found (was 100 until 2026-12-07) | Main part |
| Speed bonus | For each word: 50 − 1 per started half-second since the previous find (`50 − floor(dt / 500)`), never below 0. The first find counts from the start. | 0–50 per word |
| Finish bonus | Only if every word is found: `floor((limit − time of last find) / 2 s)` | 0–150 (5-min limit) |

**Example:** 10 words, one about every 20 s, finished at 3:20.
- Word points: 500
- Speed bonus: 10 × (50 − 40) = 100
- Finish bonus: 100 s left ÷ 2 = 50
- **Total: 650**

A slower player who finds the same 10 words about every 27 s, finishing at 4:30, gets 500 + 0 + 15 = **515**.

**Why:**
- Speed weighs as much as finding: a word's speed bonus (up to 50) can equal its base 50 points, so a very fast player can outscore a slower one who found a word more.
- Speed counts on every find, not just at the end.
- Ties are already ranked by shorter duration (`RoundRanker`).

## Option B (not chosen)

Points = 100 per word + remaining seconds at the moment the last word was found.

## How it is built

- **Client:** `scoreFor(moves, timeLimitMs, total)` in `resources/games/word-search/index.js`. Each move's `t` is the ms since start, capped at the time limit. The end screen shows the points, and the share text includes them.
- **Server:** `WordSearchVerifier::points()` mirrors `scoreFor()` using integer maths, so both give the same number. **Keep the two in step.**
- `verify()` replays the moves:
  - It flags a move whose `t` is missing, not an integer, lower than the previous `t`, or above `duration_ms`.
  - It keeps the `MIN_MS_PER_WORD` check.
  - It flags a claimed score above the recomputed one.
  - Otherwise it stores the recomputed score.
- The time limit comes from `games.config.time_limit`, with a fallback of 300 s (`DEFAULT_TIME_LIMIT`). The score sort order is descending.
- Tests: `tests/Feature/WordSearchVerifierTest.php`.
