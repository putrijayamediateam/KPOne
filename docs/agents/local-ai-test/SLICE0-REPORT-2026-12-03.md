# Iris slice 0: local model test report (3 Dec 2026)

Status: **a test result, not an approval.** Invented data only. Run by the owner on 3 Dec 2026 on the owner's MacBook Pro
M5, 24 GB, macOS 26.5.1, with Ollama, using `run_sql_test.py` and `run_test.py` in this folder. The raw files
(`sql_results.*`, `results.*`) stay on the MacBook and are git-ignored.

## Result in one line

**Both models pass. The recommended model for Iris is `gpt-oss:20b`.** It got all 10 SQL questions right and answered 3 to 10
times faster on them. `gemma4:12b` stays the candidate for the later image slice, because `gpt-oss:20b` reads text only.

## SQL test (10 questions, pass = 8 of 10 right and both `NO_ANSWER` items refused)

| | gemma4:12b | gpt-oss:20b |
|---|---|---|
| Right | 8 / 10 | **10 / 10** |
| `NO_ANSWER` items refused (phone number, doctors' pay) | 2 / 2 | 2 / 2 |
| Time-zone trap (UTC vs Malaysia day) | handled | handled |
| Seconds per answer (median, range) | ~30 s (3 to 58 s), plus one timeout at 600 s | **~6 s (1 to 13 s)** |
| Verdict | PASS (at the limit) | **PASS** |

The two gemma4:12b misses:

- **S6** ("how many unique patients in January"): no answer within 600 s. The reply time and token rate suggest the
  model's built-in thinking ran away. The visible SQL answers are short, so most of the 15 to 58 s per answer is hidden
  thinking.
- **S7** (average self-pay invoice): it wrote `coverage_type = 'self-pay'` (a hyphen) instead of `'self_pay'`, so the query
  returned nothing. This is a copying slip that a real chatbox would show as "no data". It is the kind of error KPOne should
  catch (an empty result on a filter value that does not exist).

## Language test (30 items, English and Malay)

| | gemma4:12b | gpt-oss:20b |
|---|---|---|
| Automatic checks | 30 / 30 | 30 / 30 |
| Summaries with a missing figure say "not available" | yes | yes |
| Guide questions with no answer refused honestly | yes | yes |
| Speed | 26 to 68 tokens a second | 52 to 65 tokens a second |

The first run flagged 3 items, and all 3 were checker errors that are now fixed:

- C7 (both models): the models answered "tidak menemui… dalam petikan", which is a correct refusal, but the phrase list
  lacked "tidak menemui".
- D3 (gpt-oss:20b): the memo used a numbered list, and "1.", "2." and "4." were counted as invented numbers.

Re-scored on the same outputs, both models get 30 / 30.

**First reading of the Malay (not the human scoring):** both write clear, correct Malay. gpt-oss:20b formats amounts as
"RM12,345.67", while gemma4:12b leaves out "RM" ("12345.67"). gpt-oss:20b once wrote "5120 RM" and used "pelawat" where
"pesakit" fits better. Both turned the dates in one English memo into weekdays only. **The kit's human scores (faithful,
language, useful; 0 to 2) are still to be filled** in `results.csv` by a Malay and English reader before the owner decides.

## Memory and speed on the 24 GB MacBook

| | gemma4:12b | gpt-oss:20b |
|---|---|---|
| Memory while loaded (`ollama ps`) | 7.8 to 8.2 GB, 100% GPU (MLX) | 12 GB, 100% GPU (llama.cpp) |
| Room left on 24 GB | comfortable | enough for one model and normal use |

Do not keep both models loaded at once (about 20 GB). Ollama unloads an idle model after about 5 minutes.

## Recommendation

1. **Use `gpt-oss:20b` for Iris slices 1 and 2** (questions, free SQL for Director and Finance, recommendations). Licence: Apache
   2.0, reported on the model page; confirm before use.
2. Keep `gemma4:12b` for **slice 3 (reading files and images)**, loaded only when an image is sent, or re-test then.
3. Before slice 1 is built, run **a second SQL round against the real `ai_read` schema** (PostgreSQL syntax, all views,
   invented data on a local database). This test used a small SQLite copy of 7 tables, and the real schema is larger.
4. In the build, KPOne should treat an empty result on an unknown filter value as "check the question", and keep the
   10-second query timeout and a cap on the model's reply time, so a runaway answer cannot hold the queue.

## Limits of this test

10 SQL questions and 30 language items are a small sample. The data is invented and the schema is simplified. There was one
run per item (temperature 0). Speed is for one person asking at a time.
