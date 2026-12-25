# InstaFeedback AI demonstration and evaluation

## Start the demonstration

Use the project root. Start Ollama, LanguageTool and Flask as described in [the setup guide](ollama.md). Use the Python installation that has Flask, requests, ollama and chromadb. Restart Flask after updating the retrieval code. On a new installation, run `php artisan migrate` and `npm ci` before `composer run dev`. The dev script includes the queue listener. For a separate worker, use `php artisan queue:work --tries=1 --timeout=540` with the database queue. Keep DB_QUEUE_RETRY_AFTER larger than the worker timeout. The project default is 600 seconds.

After starting the updated Flask service and before presenting, run `php artisan writing:check`. This command submits a fixed test sentence to the grammar service and makes two small model calls. It checks for passages and reports whether the second retrieval used the cache. It creates no essay record. A successful check does not measure the time needed to mark a full essay. Measure cold and warm assessment times separately.

1. Open New essay. Import a small text-based PDF, DOCX or TXT file. Check line breaks and punctuation. Scanned PDFs need transcription. Files are read locally. Only the form text is submitted. The limit is 5 MB, 30 PDF pages and 15,000 essay characters.
2. Refresh the same tab to demonstrate draft recovery. Drafts are isolated by account and original essay in browser session storage. Turn off **Save drafts in this tab** on shared machines. If copies exist, confirm their removal. The text in the current editor remains available until you leave. Signing out removes that writer’s stored drafts in this tab. Close any other open tabs separately.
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

## ELLIPSE rank comparison

Use this pilot for a cross-rubric test of relative ordering. For the original human ratings, cite Crossley et al. (2023), [Measuring second language proficiency using the English Language Learner Insight, Proficiency and Skills Evaluation (ELLIPSE) Corpus](https://benjamins.com/catalog/ijlcr.22026.cro). The [authors’ training split](https://github.com/scrosseye/ELLIPSE-Corpus) is licensed under [CC BY 4.0](https://creativecommons.org/licenses/by/4.0/). The pilot selects a subset, retains the original text and ratings, drops demographic fields and adds model scores.

1. Put the unmodified `ELLIPSE_Final_github_train.csv` in `storage/app/private`. Run `python RAG/prepare_ellipse.py` to generate or verify the pilot. Keep the full dataset and pilot outside version control.
2. Start the services in the setup guide. Run `php artisan writing:ellipse` at the project root. This uses the configured model, LanguageTool, retrieval and the normal assessment validators. Only essay text enters the assessment pipeline. No student account or submission is created.
3. Refresh **Administration** to see the default pilot progress. Completed results are available there or in `storage/app/private/ellipse-pilot`. Open `report.html` for charts and use browser print to save a PDF. Use `results.csv` for individual scores and ranks or `results.json` for metadata and attempt history. The reported elapsed time covers all attempts for each case.
4. After interruption rerun the same command. It skips all recorded cases. Use `--retry-failed` to retry failures once and retain attempt history. Use `--report-only` to export available results without inference while the run is stopped. To start a separate experiment specify a fresh directory name such as `--run=ellipse-repeat-02`. Only the default run appears on the dashboard. Keep model weights, code, retrieval corpus and settings fixed when resuming. The command checks the input checksum, model name and rubric version.

The sample includes ten texts per Overall range (1–2.5, 3–3.5, 4–5), 250–550 whitespace-separated words each and distinct topics within each group. The Python random seed is 20261225. Topic labels are insufficient to grade task fulfilment. The provisional AI total combines language and organisation, each out of 20. Human Overall remains on its original 1–5 scale.

Compute Spearman’s rho as Pearson correlation of ascending ranks among successful pairs, giving tied values their average rank. With fewer than two pairs or zero variance on either axis the statistic is undefined. Report exclusions, retries and failures. The stratification, small sample, different rubrics and uncertain training exposure limit generalisation. Avoid claims of MUET validity, agreement in marks or a benefit from retrieval based on this pilot.

### Pilot findings on 25 December 2026

Llama 3.1 8B (`llama3.1:8b`) with retrieval and rubric `uploaded_2026_11_10` returned 30 valid provisional scores in 30 attempts. The local Flask run used a copy of the 258-passage index. The input SHA-256 was `65787e5fa9a81c3c49a7d12f01d9171a6d54ffbd6a95e5137d90a9c8abd26b55`. An independent Python calculation using source Overall ratings and sums of AI component marks reproduced the exported ranks and Spearman’s ρ of **0.4562**.

| ELLIPSE Overall selection group | Essays | Median AI score out of 40 | AI range |
|---|---:|---:|---:|
| 1–2.5 | 10 | 23 | 20–26 |
| 3–3.5 | 10 | 26 | 23–27 |
| 4–5 | 10 | 26 | 23–28 |

Observed human scores ranged from 1.5 to 4.0. All ten upper-group essays had an Overall rating of 4.0. Human and AI rankings showed a positive association, with substantial overlap between groups. Equal middle and upper medians suggest limited separation in this sample. Further testing should include more upper-range scores and independent marking on the app’s own rubric. The median assessment took 116.8 seconds, the mean 132.5 seconds and the range 76.3–250.2 seconds. All exceeded the 60-second target.

## Paired comparison of provisional grading

The focused profile keeps the structured output schema in the Ollama format field and removes its duplicate from the system prompt. It asks the model to distinguish adjacent rubric bands using evidence about sustained language control and logical development. It passes up to six LanguageTool findings to the model, preserves the complete grammar report for the student and requests one item per feedback list. Task-based grading always uses the original profile. The pilot command also keeps its original profile for comparability.

1. After preparing the pilot, run `python RAG/prepare_ellipse.py --holdout`. It excludes all 30 pilot IDs and trimmed texts. With seed 20261226 it selects four ratings of 1–2.5, four of 3–3.5, two of 4 and two of 4.5–5. The same length and completeness rules apply as for the pilot.
2. Start a separate local Flask process with the normal settings and `$env:RAG_DISABLE_GUIDANCE_CACHE='1'` set in its PowerShell session. Use a separate session for normal service so student reviews keep their retrieval cache.
3. Run `php artisan writing:compare` with Laravel pointing at that process. Both profiles use the same configured Ollama model, generation settings and retrieval index. The first profile alternates by case. The command saves a checkpoint after each attempt and skips all recorded attempts on resume, including failures. Keep settings and model weights fixed.
4. Open **Administration → Grading comparison**, or inspect `storage/app/private/ellipse-comparison`. Run `php artisan writing:compare --report-only` to rebuild the three exports after completion. For an independent replication use a clean workspace with the same dataset and versions. Preserve the original results.

Compare the two profiles on complete pairs only. Separately count failed runs. The score range is descriptive and does not by itself show better ranking. Assess evidence coverage relative to the number of suggestions. A brief output may trade breadth for speed. Cache misses do not guarantee identical hardware conditions or model residency. Small sample size and deliberately balanced human ratings limit generalisation. Do not compare the new correlation directly with the previous pilot to claim improvement.

### Paired results on 25 December 2026

The holdout checksum was `809ad2be9c5499b1280261fc70bedee1ee4169cd1e1832267ea6ec0b79f7cd79`. An independent Python calculation verified all 12 human ratings against the authors’ training CSV, recomputed the AI totals from their component marks and reproduced the median times and correlations. All 36 assessments completed. Each used Llama 3.1 8B, the same 258-passage index and zero guidance cache hits.

| Profile | Spearman’s ρ | Distinct marks | Median seconds | Mean seconds | Under 60 seconds | Exact excerpts / suggestions |
|---|---:|---:|---:|---:|---:|---:|
| Original | 0.782 | 5 | 113.4 | 113.6 | 0/12 | 17/34 |
| Focused | 0.518 | 4 | 66.4 | 67.1 | 1/12 | 10/12 |
| Brief follow-up | 0.731 | 5 | 99.5 | 109.1 | 0/12 | 7/12 |

Focused grading was faster for all 12 pairs, with a 41.4% reduction in median time and poorer agreement with human ranking. It produced marks from 18 to 27, compared with 20 to 28 originally. The wider range coincided with fewer distinct scores. This experiment did not demonstrate improved discrimination. The median target of under 60 seconds remains unmet.

After observing the focused results, a separate exploratory run reused the 12 recorded original assessments. Run `php artisan writing:compare --brief` after the paired comparison to reproduce this design. The brief profile keeps the original system prompt and grammar evidence, restricting only the structured output to one item per feedback list. It was faster in six pairs. Its median was 12.3% lower, with a median within-pair saving of 6.8 seconds. Its later run time and reuse of the same sample limit direct inference. See **Administration → Brief feedback follow-up** or `storage/app/private/ellipse-brief`.

The normal provisional profile remains `original`. To test a particular profile, set `OLLAMA_PROVISIONAL_PROFILE` to `original`, `focused` or `brief` and restart any long-running queue workers after refreshing cached configuration. Full task scoring always uses the original profile. The comparison command explicitly selects its profiles regardless of that setting.

## Privacy and mobile acceptance checks

Use test accounts and synthetic drafts. Keep student information out of screenshots.

- Enter a draft, refresh, disable draft recovery and cancel the removal prompt. Confirm the copy can still be restored. Disable recovery again and confirm. Verify that the editor retains your typing and a refresh no longer restores the draft.
- With recovery enabled, save a draft and sign out. Sign in with the same test account and verify that the unsent draft is gone. Submitted essays remain in history. Test deletion and confirm that the deleted review is no longer available.
- Use HTTPS for testing from a phone. Private responses request no browser caching. Inertia history encryption is enabled on HTTPS and loopback addresses. This protects history state separately from draft storage. The draft switch controls this tab only. Saved reviews remain in the application database until deleted.
- Try the dashboard, editor, history, review report and administration at 320, 390, 768 and 1280 CSS pixels. Check keyboard navigation, long titles, file selection, feedback sections and phone text sizing. Repeat on a physical device before recording participant feedback.
- Submissions and retries share six requests per minute per account. Use simulated grading for a rate-limit test. Verify that the next request reports the wait time and another account can still submit.
