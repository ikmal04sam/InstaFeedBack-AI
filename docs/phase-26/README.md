# Phase 26 | Grading performance and queue progress

## Observed results

Two independent local trials each used the same pair of short synthetic essays with no task prompt. One queue worker processed them sequentially. The model was llama3.1:8b with the original rubric, grammar checker and retrieval. Both trials began without the grading model resident in Ollama. Both produced two validated, correctly assigned reviews and left no pending jobs. No student data was used.

| Measure | Phase 25 | Phase 26 |
|---|---:|---:|
| Context window (tokens) | 16,384 | 8,192 |
| Ollama loaded size, observed with ollama ps | 7.3 GB | 6.2 GB |
| Mean job service time | 104.21 s | 92.30 s |
| Time until both results were saved | 209.00 s | 185.37 s |
| Whole-PC median RAM use | 93.50% | 93.53% |
| Whole-PC peak RAM use | 98.93% | 97.14% |
| Whole-PC mean CPU use | 53.99% | 62.39% |
| Whole-PC peak CPU use | 92.58% | 100% |

The last result arrived 23.63 seconds earlier (11.3%) in the second trial. The first trial processed the online learning essay first, the second trial processed the garden essay first. Model loading, caching, ordering and unrelated PC activity could affect the difference. CPU utilization rose and median RAM use was essentially unchanged. Keep a single worker. A longer randomized comparison is needed before claiming a sustained speed improvement. These results do not establish grading accuracy.

The optimized prompts used 2,161 and 2,061 input tokens and generated 433 and 445 tokens. Both reported a normal stop. For the short provisional path the application uses 8,192 tokens only with the configured llama3.1:8b model, retrieval, original prompt profile, progress callback and bounded input. A reported prompt count at or above 6,656 triggers a full-size retry. The 1,536-token generation limit is unchanged. Longer inputs and task-based reviews retain 16,384 tokens. Set OLLAMA_SHORT_CONTEXT=false in .env and refresh the worker to revert.

## Student dashboard

Students see the number of reviews estimated ahead of them, a queue / grammar / feedback indicator and a rough time to completion. Queue ordering uses state update time with ID as a tie breaker. This approximation can differ from actual job order for simultaneous submissions or retries. The estimate uses the median duration of the most recent 30 completed background assessments, falling back to two minutes until five observations are available. Each review ahead counts as one full slot. Active stages use elapsed time since the last transition. An overdue review loses its time estimate. The page refreshes review status every 12 seconds behind other writers or every five seconds otherwise while visible. Completion triggers a summary refresh.

## Reproduction

See [Phase 25](../phase-25/README.md) for isolation and method. Run from the application root during a quiet period. The live AI services must be running. These commands use separate temporary databases and leave timestamped raw observations under docs/phase-25 and docs/phase-26 respectively.

~~~powershell
python -B tests/Load/run.py real 2
python -B tests/Load/run.py real 2 --short-context
~~~

Allow the model to unload between trials for comparable cold starts. The machine-wide readings include other processes. The local test excludes public network latency and browser polling.

- [Baseline observations](../phase-25/20261226-120420-real-2.json)
- [Adaptive context observations](20261226-152614-real-2.json)
