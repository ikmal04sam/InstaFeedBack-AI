# Phase 25 | Multi-user assessment testing

Open **report.html** in a browser. The file works offline and has a class-size slider for estimating the last student's wait. The two CSV files open in Excel. A JSON file preserves the observations for each trial. The report includes all trial files in this directory and uses the latest real pair for its timeline.

## Method

This is a local application benchmark on the Windows hosting PC. PostgreSQL 18, Laravel and the Laravel database queue are real in every trial. The runner creates a fresh database from template0 for each trial, runs the migrations and seeds synthetic users. Before any application writes it checks the database name. The database is removed in the runner's cleanup step. The real trial shares the existing LanguageTool, RAG, vector index and Ollama services. It can compete with live grading. Run it with the production queue idle.

Each synthetic writer has a separate PHP process. After all writers report ready, the runner releases them together. Each sends a POST through the Laravel HTTP kernel with a pre-authenticated synthetic user and CSRF token. These are in-process requests. Timing excludes browser rendering, login, Apache, Cloudflare and internet latency. Session and cache storage are process-local to isolate the trials. The benchmark does not measure a shared rate limiter under load.

After all submissions return, a single consumer reads the database queue using Laravel's pop and fire operations. This models one grading worker. It includes consumer startup in the first wait and excludes the normal worker's idle polling delay. The harness checks each popped ID against ascending queued job IDs. Order among simultaneously submitted requests depends on insertion order. Numbered writers need not receive feedback in writer-number order. The worker verifies each saved result's owner, synthetic title and cleared draft. Each trial checks the saved count and empty queue.

## Workloads

- **Real pair** uses two different short English essays, without a task prompt. The configured llama3.1:8b pipeline handles the assessments. No human grading accuracy claim follows from this timing test.
- **Submission bursts** use one, two, five and ten concurrent synthetic writers. Fixed grammar and assessment responses replace the external services. These trials measure how the submission path and queue handle requests. They do not establish how quickly the AI can grade a class.
- **Duplicate** releases five submissions from the same writer with the same UUID. One saved review is the expected outcome.
- **Fault** substitutes HTTP 503 for the assessment response. A new request exercises the application's retry route with a successful fixture. The worker must save exactly one result. This simulates a service failure, not a machine crash.

## Measurements

- Submission time spans the internal authenticated POST through response termination. The median and nearest-rank 95th percentile pool individual submissions of the same burst size. Short trials provide descriptive results only.
- Queue time runs from the submission response to the worker starting that job. Service time covers the first job execution including validation and persistence. Turnaround runs from submission start to the final job's completion, including the retry when applicable. Review dashboard polling may delay what the student sees.
- CPU and physical memory utilization are for the entire PC. The runner samples Windows GetSystemTimes and GlobalMemoryStatusEx approximately once per second, plus a final partial interval. The recorded peaks are sampled values. Other programs may contribute. GPU use is not measured.
- The calculator assumes one worker grading similar essays sequentially. It excludes overhead, queue backlog, retries and model variability. It is a planning estimate, not a service guarantee or a maximum supported class size.

## Reproduce

Use PowerShell in the project root with PostgreSQL running and a local role allowed to create temporary databases. Start the AI services manually before a real trial. Use only the Python entry point. Each run creates a new timestamped result. Copy prior results elsewhere before running a distinct experiment if the report should only include the new trials.

~~~powershell
python -B tests/Load/run.py real 2
foreach ($size in 1,2,5,10,1,2,5,10,1,2,5,10) {
    python -B tests/Load/run.py fixture $size
}
python -B tests/Load/run.py duplicate 5
python -B tests/Load/run.py fault 1
python -B tests/Load/summarize.py
~~~

The real workload is capped at two submissions per trial. The synthetic fixture workload is capped at ten. A failed trial should be investigated using its original JSON. If a process is forcibly terminated, check for the exact temporary database name printed at startup before cleaning up. Do not remove the production database.

## Chapter 4 findings from the 26 December 2026 run

All 15 local trials passed their defined checks. The two synthetic writers submitted within the same millisecond. Both requests returned in approximately 226 ms. The first student received a saved result after 139.22 s. The second waited 139.01 s after submission before grading began and received a saved result after 209.00 s. Queue order matched ascending job IDs. The two processing times were 138.65 s and 69.76 s, averaging 104.21 s. With only two different essays the cause of this variation cannot be isolated.

| Simultaneous writers | Trials with simulated AI | Saved / submitted | Median submission (ms) | P95 submission (ms) |
|---:|---:|---:|---:|---:|
| 1 | 3 | 3 / 3 | 219.71 | 225.74 |
| 2 | 3 | 6 / 6 | 251.60 | 390.09 |
| 5 | 3 | 15 / 15 | 373.45 | 508.78 |
| 10 | 3 | 30 / 30 | 505.47 | 2347.37 |

The application saved all 54 submissions across the twelve simulated bursts. Latency varied across ten-writer trials, with trial medians of 505.47, 2347.09 and 447.10 ms. Five simultaneous requests with a shared token produced one review. A separate simulated HTTP 503 left the run in a failed state with no essay saved. Retrying through the application produced exactly one saved review. No test queue retained pending work.

The real trial recorded 208 system-wide samples. CPU utilization averaged 53.99% and peaked at 92.58%. Median physical memory use was 93.50%, with seven samples at or above 95% and a peak of 98.93%. These figures include other software running on the host. Memory headroom is a concern for additional model processes. Retain one worker and stagger live demonstrations until repeated measurements with representative student essays show sufficient headroom.

The model-based estimate for ten similar essays on one worker is approximately 17 minutes 22 seconds of service time. A ten-student real grading trial was not performed. For the demonstration, allow at least five minutes for a pair of short essays and retain a previously graded example as a fallback. Repeat real trials across essay lengths, warm and cold model starts and different times of day before setting a formal service target.
