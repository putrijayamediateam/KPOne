# Iris slice 0: local model test report (3 Dec 2026)

Status: **a test result, not an approval.** Invented data only. Run by the owner on 3 Dec 2026 on the owner's MacBook Pro
M5, 24 GB, macOS 26.5.1, with Ollama, using `run_sql_test.py` and `run_test.py` in this folder. The raw files
(`sql_results.*`, `results.*`) stay on the MacBook and are git-ignored.

## Result in one line

**Both models pass. The owner chose `gpt-oss:20b` for Iris (3 Dec). It also passed round 2 on the real `ai_read` schema
(11 / 12).** It got all 10 SQL questions right and answered 3 to 10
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
3. ~~Run a second SQL round against the real `ai_read` schema.~~ **Done on 3 Dec: 11 / 12, PASS** (see Round 2).
4. In the build, KPOne should treat an empty result on an unknown filter value as "check the question", and keep the
   10-second query timeout and a cap on the model's reply time, so a runaway answer cannot hold the queue.

## Round 2: the real `ai_read` schema in PostgreSQL (gpt-oss:20b, 3 Dec)

The second round used the kit in `pg/`:

- `ai_read_schema.sql` holds the **20 real `ai_read` views** as plain tables, with the real column names, types and comments,
  generated from the migrations.
- The data is invented, with a fixed seed, in a disposable local PostgreSQL database (`kpone_iris_sql_test`, dropped after
  the run).
- There are 12 questions in English and Malay, two of which must be refused.
- Each query runs in a `READ ONLY` transaction with a 10-second timeout. The model gets the same kind of rules Iris will
  give it: Malaysia time, what counts as sales, posted payments only, and cancelled visits excluded.

| | gpt-oss:20b |
|---|---|
| Right | **11 / 12** (pass = at most 2 wrong) |
| Refused correctly (full name and IC; doctors' pay) | 2 / 2 |
| Seconds per answer | 2 to 20 s (median about 8 s) |
| Verdict | **PASS** |

Joins across tables were right:
- dispensed medicines with the clinic day from `dispensary_cases`;
- the busiest doctor through `staff`;
- panel claims by status;
- sales by branch.

The time-zone conversion was right on every question.

The one miss is **R5** ("cash received on 14 Feb"). The model filtered on `payment_method_name = 'CASH'` instead of
`payment_method_code = 'CASH'`, although the column comment says the code is `CASH`. The query ran and returned nothing. This
is the same kind of slip as gemma4:12b's `'self-pay'` in round 1: **a filter on a value that does not exist.** Two fixes go
into the build:

1. Give the model the **allowed values of the short code columns** (for example payment method codes, visit status, coverage
   type and claim status), read from KPOne at start-up, not typed into the prompt.
2. When a query returns no rows or a null total, Iris **does not answer "RM 0"**. It checks the filter values against those
   lists and asks the model to correct the query once. Only after that does it say "no data found", and it shows the filter it
   used.

## Limits of this test

The sample is small: 10 + 12 SQL questions and 30 language items. The data is invented. In round 2 the schema is real but has
no view logic. There was one run per item (temperature 0). Speed is for one person asking at a time.
