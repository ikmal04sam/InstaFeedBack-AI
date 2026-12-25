# InstaFeedback AI demonstration and evaluation

## Start the demonstration

Use the project root. Start Ollama, LanguageTool and Flask as described in [the setup guide](ollama.md). Use the Python installation that has Flask, requests, ollama and chromadb. Restart Flask after updating the retrieval code. On a new installation, run `php artisan migrate` and `npm ci` before `composer run dev`. The dev script includes the queue listener. For a separate worker, use `php artisan queue:work --tries=1 --timeout=540` with the database queue. Keep DB_QUEUE_RETRY_AFTER larger than the worker timeout. The project default is 600 seconds.

1. Open New essay. Import a small text-based PDF, DOCX or TXT file. Check line breaks and punctuation. Scanned PDFs need transcription. Files are read locally. Only the form text is submitted. The limit is 5 MB, 30 PDF pages and 15,000 essay characters.
2. Refresh the same tab to demonstrate draft recovery. Drafts are isolated by account and original essay in browser session storage. Discard changes on shared machines. Closing the tab can lose unsent edits.
3. Submit with a question for a score out of 60 or without one for a score out of 40. Leave background review off if there is no worker. With it selected, move to history while the worker runs. If a submission is waiting, choose **Review here now** to process it in the current tab. Pending drafts are encrypted in the database. A failed draft stays available for retry or discard. Discard prevents saving a result but an already running inference can finish.
4. Open the report. Review the text excerpt next to a suggestion and check whether the advice fits the sentence. The server checks exact text membership only. A matching excerpt cannot establish that the explanation is correct.
5. Apply a correction, revise the essay and submit again. Open Compare both drafts. A changed question or rubric suppresses mark differences. Previous versions remain accessible unless deleted.
6. Open the dashboard. Select the same marking scale. The practice panel considers the latest six submissions on that scale with usable word counts and grammar data. A LanguageTool rule must appear on at least two submissions. The top three rules are ranked by number of affected reviews and then sum of rates. Rates are flags × 100 / word count. Different drafts of the same text count as separate reviews. Flags are suggestions for inspection and can include false positives.
7. Rate usefulness from 1 to 5 and record a specific inaccuracy if appropriate. These are subjective ratings. They do not measure scoring agreement.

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
| | Find a saved review and export it | | | | |

Separate usability observations, subjective ratings and scoring agreement in the report. Document unsuccessful attempts as well as successful ones.
