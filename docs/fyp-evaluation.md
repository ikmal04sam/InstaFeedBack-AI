# InstaFeedback AI demonstration and evaluation

## Start the demonstration

Use the project root. Start Ollama, LanguageTool and Flask as described in [the setup guide](ollama.md). Use the Python installation that has Flask, requests, ollama and chromadb. Restart Flask after updating the retrieval code. On a new installation, run `php artisan migrate` and `npm ci` before `composer run dev`. The dev script includes the queue listener. For a separate worker, use `php artisan queue:work --tries=1 --timeout=540` with the database queue. Keep DB_QUEUE_RETRY_AFTER larger than the worker timeout. The project default is 600 seconds.

After starting the updated Flask service and before presenting, run `php artisan writing:check`. This command submits a fixed test sentence to the grammar service and makes two small model calls. It checks for passages and reports whether the second retrieval used the cache. It creates no essay record. A successful check does not measure the time needed to mark a full essay. Measure cold and warm assessment times separately.

1. Open New essay. Import a small text-based PDF, DOCX or TXT file. Check line breaks and punctuation. Scanned PDFs need transcription. Files are read locally. Only the form text is submitted. The limit is 5 MB, 30 PDF pages and 15,000 essay characters.
2. Refresh the same tab to demonstrate draft recovery. Drafts are isolated by account and original essay in browser session storage. Discard changes on shared machines. Closing the tab can lose unsent edits.
3. Submit with a question for a score out of 60 or without one for a score out of 40. Leave background review off if there is no worker. With it selected, move to history while the worker runs. If a submission is waiting, choose **Review here now** to process it in the current tab. Pending drafts are encrypted in the database. A failed draft stays available for retry or discard. Discard prevents saving a result but an already running inference can finish.
4. Open the report. Review the text excerpt next to a suggestion and check whether the advice fits the sentence. The server checks exact text membership only. A matching excerpt cannot establish that the explanation is correct.
5. Apply a correction, revise the essay and submit again. Open Compare both drafts. A changed question or rubric suppresses mark differences. Previous versions remain accessible unless deleted.
6. Open the dashboard. Select the same marking scale. The practice panel considers the latest six submissions on that scale with usable word counts and grammar data. A LanguageTool rule must appear on at least two submissions. The top three rules are ranked by number of affected reviews and then sum of rates. Rates are flags × 100 / word count. Different drafts of the same text count as separate reviews. Flags are suggestions for inspection and can include false positives.
7. Rate usefulness from 1 to 5 and record a specific inaccuracy if appropriate. These are subjective ratings. They do not measure scoring agreement.

## Demonstrate the tutor and exercises

1. Open an assessed draft in Review history. Select **AI tutor** and ask “Which change would improve my organisation, and why?” Check the answer against the draft, then ask a follow-up. Point out that the recorded marks stay unchanged.
2. Expand **Retrieved guidance** under a reply or in the assessment overview. The source filename and passage number identify an indexed text chunk. Each excerpt is the opening of a passage supplied to the model. Retrieval alone cannot show that the model relied on it. Older reports may lack references.
3. Select **Clear chat** if you want to remove the entire discussion. The report shows the most recent 20 exchanges. The model receives at most the last three as context. The database encrypts questions and replies. Deleting the original essay removes its conversation.
4. Open **Grammar practice** on the dashboard. Without a recurring rule, the quiz draws from all 21 questions. When the same rule appears across reviews, the selected scale determines the priority topics. The app uses a fixed question bank, selects the least attempted topics and questions, and grades answers on the server. Check an answer and read the explanation. Demonstrate an incorrect answer as well.
5. Set a weekly target of 1 to 50 answers. Every submitted answer counts towards the goal, while accuracy is shown separately. Weekly totals reset at midnight on Monday in Malaysia. All-time results span marking scales. Repeat attempts on this small bank can reflect memorisation.

For retrieval, the Flask process caches up to 32 sets of document passages keyed by a digest of the draft. Cached passages can be reused for five minutes. Restart Flask after replacing the index. Ollama receives a ten-minute model keep-alive request. Hardware and memory pressure can affect residency.

## Research question

Does including retrieved writing guidance reduce absolute disagreement with a human marker on previously unseen essays?

### Inputs

Prepare consented, de-identified examples with independent teacher marks. Exclude these essays and their revisions from the retrieval index, prompt design and tuning. Split by writer. Decide the sample size, exclusion criteria and primary measure before inspecting results. Where possible, obtain two independent marks and document how disagreements are resolved. Keep the teacher unaware of the AI scores.

Store a JSON array under `storage/app/private`. Use a non-identifying case ID. Each case requires content and a human object containing integer language and organisation scores from 0 to 20. Include task and human.task_fulfilment together for the full scale. See [synthetic input](../tests/Fixtures/writing-smoke.json) for the format. Its marks are arbitrary placeholders for a software check and must be excluded from research.

### Run the comparison

```powershell
php artisan writing:evaluate storage/app/private/cases.json storage/app/private/results-01.json
```

Each case runs twice. Both conditions use the same question, model, rubric, grammar pipeline, generation settings and output checks. The baseline omits retrieved passages. Order alternates by case to distribute startup costs. Normal student submissions always require retrieval. The output contains case IDs, marks, elapsed times, model name and rubric version. It excludes essay text and never inserts study cases into the dashboard. Use a new output name for every run.

Record the Git revision, model digest, embedding model, retrieval corpus version, LanguageTool version, hardware and run date separately. Repeat with the same cases to inspect variability. Keep private files out of the repository.

### Check scoring consistency and grammar detection

For a repeated comparison, run the following command with a fresh output name.

```powershell
php artisan writing:evaluate storage/app/private/cases.json storage/app/private/repeated-01.json --repeats=3
```

Choose 1 to 20 repeats. Three repeats make six assessments per essay. The command alternates condition order across cases and repeats. It logs retrieval cache hits, per-condition elapsed time and failures. A pair contributes to score metrics only when both assessments succeed. Report the distinct essay count and the paired attempt count separately. Repeats from one writer are correlated.

- RMSE is the square root of mean squared error in marks. It gives larger disagreements more weight than MAE.
- Quadratic weighted kappa compares observed squared differences with expected differences under independent rating distributions. It is unavailable with fewer than two distinct paired cases or zero expected disagreement.
- Within-case sample standard deviation uses at least two completed pairs for that essay. Lower values indicate more consistent scoring. A consistent result can still disagree with the teacher.
- To evaluate grammar, add a `grammar` array to each independently annotated input. For example, `"grammar": [{"offset": 15, "length": 5}]` marks the five letters in “gives” in the synthetic fixture. Count UTF-16 units from zero after trimming the essay. An empty list means the annotator found no errors. Omit the field for unannotated cases.
- Precision, recall and F1 use exact unique span matches from the first available successful assessment per annotated case. Grammar checking precedes retrieval in both conditions. These metrics assess detection only. Independently review the quality of suggested replacements and explanations. Undefined ratios appear as null.

### Analyse and report

Report 40-mark and 60-mark samples separately. For each condition, include attempts, failures, completed pairs, mean absolute error in marks, mean signed error (AI minus teacher) and elapsed time. Positive signed error means higher AI marks. Lower mean absolute error indicates closer agreement. Compare paired absolute errors on identical cases. Report uncertainty across writers when a writer contributes multiple cases. Check component-level disagreements in the output. Blank averages mean no completed pairs. A nonzero exit may still leave a partial results file.

For a qualitative check, have a reviewer label each suggested correction as appropriate, incorrect or unclear. Record missed issues separately. To evaluate learning, use independently marked unseen writing tasks before and after practice. Changes between revisions of one essay alone cannot establish learning.

### Usability observation sheet

Use one row per participant and task. Avoid collecting names or essay text in the log.

| Participant code | Task | Completed unaided | Time in seconds | Errors or help needed | Usefulness 1–5 |
|---|---|---|---|---|---|
| | Import and restore a draft | | | | |
| | Locate and explain a flagged sentence | | | | |
| | Submit a revision and find a changed mark | | | | |
| | Identify a recurring issue and a suitable practice task | | | | |
| | Ask the tutor a follow-up and check a retrieved passage | | | | |
| | Answer a question and interpret the weekly goal | | | | |
| | Find a saved review and export it | | | | |

Separate usability observations, subjective ratings and scoring agreement in the report. Document unsuccessful attempts as well as successful ones.

## Administration and review checks

Run `php artisan migrate` on an existing installation. Restart Flask and any persistent queue workers after deploying the code. Grant access to an existing account with `php artisan admin:access user@example.com`. Append `--revoke` to remove the grant. Reload the page after a role change. Open **Administration** at `/admin` and select 7, 30 or 90 days. **Refresh** checks the local services again. The protected Flask endpoint `/api/status` checks availability, installed model names and the index size. A healthy result cannot establish that a full assessment will succeed.

The selected period includes today in Malaysia time. Account and essay totals reflect the current database. Ratings are grouped by the date a review was saved. Deleted essays disappear from these counts. The daily CSV contains aggregates only. The queue panel shows current records, including failed jobs still available for retry.

Monitoring starts at deployment. Each foreground or background evaluation that returns or throws records one anonymous event. Retries count separately. Completion rate divides completed evaluations by recorded attempts. Mean time divides completed_ms by completed. Queue delays, database saves, tutor calls and benchmark cases are excluded. A cancelled job may finish evaluating without saving an essay. A killed process may leave no event. Failure categories are inferred from service errors. Do not reconstruct earlier failure rates from saved essays.

New reviews check selected numerical score statements and direct attributions such as “you wrote”. Unmatched suggestion excerpts are omitted and flagged. Whole-draft advice may have no matching excerpt. A prompt asks for confirmation if a correction changes detected numbers, negations or modal verbs. These rules can miss changes in meaning. The retrieval filter excludes passages with non-positive cosine similarity. Inspect the actual sources to judge relevance and ask a human reviewer to check disputed marks.

## Compare installed graders

Use a separate output path per model. The override applies only to the command.

```powershell
php artisan writing:evaluate storage/app/private/cases.json storage/app/private/llama-results.json --model=llama3.1:8b --repeats=3
php artisan writing:evaluate storage/app/private/cases.json storage/app/private/muet-results.json --model=muet-grader:latest --repeats=3
```

Keep case order, hardware and services the same. Record warm-up and cache conditions. The bundled writing-smoke fixture has placeholder marks. Use it only for checking that the pipeline runs. For an accuracy comparison, use anonymised, independently marked essays and include failed cases in the report.

### Local smoke test on 25 December 2026

One synthetic case from `tests/Fixtures/writing-smoke.json` ran through an isolated Flask instance with a copy of the 258-passage index. Each model ran with retrieval first and then without it. All four assessments completed. Elapsed times include the grammar check.

| Installed model | With retrieval | Without retrieval |
|---|---:|---:|
| llama3.1:8b | 159.042 s | 80.338 s |
| muet-grader:latest | 212.718 s | 158.487 s |

The first call may include model loading. Cache state and run order were uncontrolled. These observations cannot isolate retrieval overhead, estimate typical latency or establish which grader is more accurate. Memory use was not measured.
