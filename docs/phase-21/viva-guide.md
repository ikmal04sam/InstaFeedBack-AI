# InstaFeedback AI viva guide

## Before presenting

Use the [technical report](../phase-20/report.pdf) for the design diagrams and the [evaluation guide](../fyp-evaluation.md) for experiment details. The Phase 20 report describes the earlier build. Phase 21 adds the online questionnaire and increases the test count to 128.

- On a new installation, apply migrations with `php artisan migrate` and build the frontend with `npm.cmd run build`. Start the project and its local services using [the setup guide](../ollama.md). Check the queue worker before selecting background review.
- Run `php artisan writing:check` before the session. Keep a synthetic review, a linked revision and an example of a recurring grammar issue available. Never project private comments or participant details.
- Use separate browser profiles for the student and administrator accounts. Keep a copy of the presentation locally. If required, add your name, programme, institution and supervisor to the title slide.
- The online questionnaire uses one response per account. Give each participant a separate study account. The [offline questionnaire](../phase-20/uat.html) remains a separate alternative. Its downloads do not feed the website. Avoid counting a participant twice.

## Eight-minute script

### 0:00–0:45 • Slide 1

“I built InstaFeedback AI to help English learners decide what to revise. I wanted to know whether students could connect a suggestion to their own writing. I also examined how closely a local model ranked essays compared with human readers.”

### 0:45–1:45 • Slide 2 and the editor

Open **UAT questionnaire**, download the sample and open the editor in a new tab. Import the sample, add the independent reading question and submit in the background.

“Look at the first sentence. The subject is plural, so I would change ‘enjoys’ to ‘enjoy’. The writer can inspect that change before accepting it. I’ll let the live assessment run while I explain the marking rules.”

### 1:45–2:35 • Slide 3

“A complete question lets the model assess task fulfilment. Without it, I cannot tell whether the writer answered the assignment. I therefore exclude that component and show a provisional score out of 40.”

Show the three components of a prepared full review. Explain the CEFR estimate separately.

### 2:35–3:50 • Slide 4 and a prepared report

“Laravel checks the writer’s identity. Flask requests grammar findings and retrieves writing guidance. The model returns structured feedback. Laravel validates the components and calculates the total before saving the review.”

Show a suggestion with a matching excerpt. Explain why the student should still check the advice. Open a linked revision and point out one change in the text. If live services are slow, identify the saved example clearly.

### 3:50–4:55 • Slide 5

“The ELLIPSE pilot used 30 essays. I kept the human scores hidden from the model. The human scale runs from 1 to 5, and the AI used its provisional 40-mark scale. Spearman correlation compares their ordering. The pilot result was 0.456, and the middle and upper groups had the same median AI mark.”

### 4:55–6:10 • Slide 6

“I used 12 different essays for the paired comparison and alternated which version ran first. The focused version reduced median time by 41.4 percent, but its ranking correlation dropped from 0.782 to 0.518. Only one focused run finished in under a minute. I kept the original grader as the default.”

Open **Administration → Grading comparison**. Explain that the brief follow-up reused the second sample and earlier original timings.

### 6:10–7:15 • Slide 7 and the questionnaire

“Participation is voluntary. Students can skip individual tasks and leave ratings blank. Active work and system waiting are separate measures. Each account can update its response or withdraw.”

Show the questionnaire without submitting a test entry. Open **Administration → UAT results**. If there are no responses, describe the planned study. Keep the comment sections closed. Explain that the summary CSV excludes free text.

### 7:15–8:00 • Slide 8

“The software passed 128 automated tests. I still need participant evidence to assess usability and independent marking against the same rubric to assess scoring agreement. The live demonstration shows how a student can inspect an edit and decide whether to revise.”

Return to the live review if ready. If the service failed, show the status panel and explain the retry path.

## Likely examiner questions

**Why use a local model?**  
The project can run inference on the configured machine. Hardware capacity limits speed. Local processing still requires account permissions, careful storage and a study procedure.

**Why use retrieval?**  
Retrieval gives the model relevant writing guidance and lets writers inspect excerpts. All three versions in this comparison used retrieval. I cannot isolate its contribution without comparing matched runs with and without it.

**Does 0.782 mean 78.2% accuracy?**  
No. It describes association between two sets of ranks on 12 essays. Scores can follow a similar order while differing substantially in absolute marks.

**Why is the second correlation higher than the pilot?**  
The samples differ. The second set deliberately includes two essays above 4.0. The valid profile comparison uses the same 12 essays for both versions.

**Can this replace a MUET examiner?**  
I have no evidence for that claim. A suitable follow-up would collect complete questions and independently marked scripts, estimate agreement among human markers and compare the AI against the same rubric.

**How does the dashboard calculate task completion?**  
It divides unaided completions by all attempts for that task. Assisted and unsuccessful attempts stay in the denominator. Skipped tasks do not. Missing durations do not become zero. Ratings exclude blanks and “No opinion” from the median and report them separately.

**Is the questionnaire anonymous?**  
No. The application links encrypted answers to one user ID so the participant can edit or withdraw. Account deletion removes the record. Administrators can read comments without account labels, but a participant might identify themselves in the text. Previously downloaded totals remain outside the application.

**What changed in the database?**  
The new uat_responses table has a unique user_id foreign key, encrypted answers, consented_at and timestamps. The unique key limits each account to one current response. A new submission replaces the earlier answers.

**What remains before collecting data?**  
Follow the institution’s consent process. Pilot the tasks on the target devices. Define the sample, exclusions and retention period before inviting participants. Keep facilitator observations separate from self-reported responses.

