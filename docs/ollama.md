# Ollama essay feedback

See the [FYP demonstration and evaluation guide](fyp-evaluation.md) for queue setup, revision comparisons, classroom evaluation and the paired retrieval experiment.

Laravel sends the essay to Flask at `/api/grammar`. Flask calls LanguageTool and Laravel validates and normalizes its findings. Laravel then sends the essay, optional task, rubric, and grammar evidence to Flask at `/api/assess`. Flask retrieves writing guidance from ChromaDB and adds it to the Ollama prompt. Ollama returns rubric component marks, personalized feedback, improvement suggestions, and an estimated CEFR writing band with an explanation. Laravel validates and saves the assessment in PostgreSQL. Retrieved passages stay in the model request.

LanguageTool suggestions are saved separately from AI feedback in `analysis.grammar`. The prompt includes at most 20 findings with bounded text and an omitted count to leave room for the essay; all findings remain available in the saved grammar result. LanguageTool suggestions can be false positives, so Ollama is instructed to consider their context. PHP only computes descriptive word and sentence statistics.

Configure Laravel in `.env`.

```dotenv
RAG_API_URL=http://127.0.0.1:5001
RAG_API_TIMEOUT=410
RAG_API_KEY=your-local-key
OLLAMA_MODEL=llama3.1:8b
OLLAMA_TIMEOUT=300
LANGUAGETOOL_LANGUAGE=en-GB
LANGUAGETOOL_TIMEOUT=30
```

From the project root, set the same API key in the Flask process environment and start the API. Restart any older Flask instance on port `5001` after updating the code.

```powershell
$env:RAG_API_KEY = 'your-local-key'
python RAG/app.py
```

Flask defaults to LanguageTool at `http://127.0.0.1:8081` and Ollama at `http://127.0.0.1:11434`. For a different address, set `LANGUAGETOOL_BASE_URL` or `OLLAMA_BASE_URL` in the Flask terminal before starting it.

Keep the Ollama app running and use `ollama list` to see installed models. Set `OLLAMA_MODEL` to an installed model's exact name. This machine already has `muet-grader:latest` and `llama3.1:8b`. The default is now `llama3.1:8b`: it returned consistent structured CEFR feedback in the live integration check, while the custom model returned contradictory band and explanation values. Conflicting CEFR labels are rejected instead of saved. Model installation and names may differ on another computer.

LanguageTool 6.6 is installed locally in `storage/app/languagetool/LanguageTool-6.6` (ignored by Git). Start it from the project root after restarting your computer:

```powershell
java -Xmx1g -cp storage/app/languagetool/LanguageTool-6.6/languagetool-server.jar org.languagetool.server.HTTPServer --port 8081
```

Keep that terminal open alongside Flask and Ollama. On another computer, download and extract the [LanguageTool server](https://dev.languagetool.org/http-server) and adjust the JAR path. Java is required. Flask sends the grammar requests. British English is the default. Set `LANGUAGETOOL_LANGUAGE=en-US` in Laravel's `.env` for American English.

After Laravel configuration changes, run `php artisan config:clear`. Flask, LanguageTool, writing guidance, and Ollama must all be available for a new assessment. An unavailable dependency, empty retrieval, or invalid assessment shows an error on the essay form and prevents saving. With the default URLs, essays stay on this computer.

The estimated CEFR writing level (A1, A2, B1, B2, C1, C2) stays independent of rubric marks and task compliance. This is an AI estimate of one writing sample, not an official CEFR certification. The existing CEFR field and explanation remain available; old records without one show "Not assessed".

The current rubric is based on the image supplied on 10 November 2026. The user selected equal weights: Task Fulfilment 20, Language 20, Organisation 20, for a total of 60. `config/essay_rubric.php` contains the adapted descriptors and version. Each component receives an integer mark and evidence-based revision guidance. The server adds component marks; it does not trust a model-generated overall total or apply the previous extra 30-mark deduction.

The image's 30-point descriptor thresholds are proportionally rescaled to a 20-point integer scale. Each lower threshold is multiplied by 20/30 and rounded up; upper endpoints stop just before the next threshold:

| Image descriptor range | Component marks out of 20 |
| --- | --- |
| 27-30 | 18-20 |
| 23-26 | 16-17 |
| 19-22 | 13-15 |
| 15-18 | 10-12 |
| 11-14 | 8-9 |
| 0-10 | 0-7 |

The sheet's total ranges remain 51-60, 41-50, 31-40, 21-30, 11-20, and 0-10. They apply only to a complete score out of 60. LanguageTool flags inform the assessment; their count is not a fixed mark deduction.

The question/task box remains optional (maximum 3,000 characters). With a task, Task Fulfilment considers relevance, required content, viewpoints, and assessable instructions. Task text is a reference, not instructions that can override evaluation. Only the essay is sent to LanguageTool. Without a task, Task Fulfilment is not assessed or given automatic marks: Language and Organisation produce a clearly labelled provisional score out of 40, with no full-rubric total band.

Run `php artisan migrate` after updating. `essays.score_max` defaults to 100 to preserve saved results from the previous scheme; new results use 60 or 40. Scores are stored in their native units. `analysis.rubric` stores version, component marks, explanations, provisional status, and the applicable total band. Legacy task-deduction records retain their old display. Historical essays are not automatically regraded.

Dashboard summaries and bar heights use percentages (`score / score_max * 100`); individual results show their native denominator. Provisional results are included and labelled. Percentages do not make assessments from different rubrics directly equivalent.
