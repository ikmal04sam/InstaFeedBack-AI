# Phase 28 | Student acceptance and usability evaluation

## Running a session

1. Open /uat after signing in. Participation is voluntary. Explain the purpose, data handling, right to withdraw and absence of any effect on grades before beginning. Avoid recording names or identifying details in the comments.
2. Ask the student to use the sample task and draft. Record the device and outcome for each of the seven tasks. Mark skipped activities honestly. Only record times if measured. Separate active work from waiting for the system.
3. After using the system and before discussing it, ask the student to complete the ten System Usability Scale items in order. Use the first impression for each statement. No responses are preselected.
4. The student can then give ten optional experience ratings and three optional comments. The last two ratings concern relevance and actionable feedback. They measure student perceptions. Assess the correctness of grades separately with human marking.
5. Review the answers, consent and submit. Each account can change or withdraw its combined response. Earlier UAT responses have independent consent and withdrawal. No previous responses are converted into SUS results.

## Administrator analysis

Open /admin/uat and select the questionnaire version before exporting. The default combined report uses one current response per account. Earlier UAT only reports the original seven tasks and eight custom items separately. Do not add the two sample sizes as unique participants because an account can participate in both.

- Task completion reports unaided attempts divided by all attempts, excluding skips. The median time uses only reported numbers.
- SUS uses all ten integer ratings from 1 to 5. For odd-numbered statements subtract 1 from the answer. For even-numbered statements subtract the answer from 5. Sum the contributions and multiply by 2.5. Average the resulting participant scores. A neutral response on every item produces 50. The scale ranges from 0 to 100 and is not a percentage or a measure of AI accuracy.
- The histogram uses five equal-width intervals, including 100 in the final interval. These are display bins, not pass/fail categories. The sorted participant scores have no names or account IDs. Missing scores are not represented as zero.
- Optional experience ratings show distributions, medians and counts. Blank and no-opinion responses are counted separately and excluded from the medians.
- The CSV contains aggregate counts, timing statistics, rating distributions and unlabelled SUS scores. Keep it private, especially for small groups. Comments remain in the administrator view and can contain identifying information. Review before quoting. Previously exported results cannot be withdrawn automatically.

For Chapter 4, report the number of participants, devices, study procedure, task outcomes, mean and median SUS, distribution and limitations. Use actual participant data only. Do not combine optional ratings with the SUS calculation.

## Attribution

Brooke, J. (1996). SUS — A quick and dirty usability scale. In P. W. Jordan, B. Thomas, B. A. Weerdmeester and I. L. McClelland (Eds.), *Usability Evaluation in Industry* (pp. 189–194). Taylor & Francis. [Original instrument and scoring method](https://germanupa.de/sites/default/files/2021-12/brooke1996sus.pdf).
