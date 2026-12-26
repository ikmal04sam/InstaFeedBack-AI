import { Link } from '@inertiajs/react';
import { PencilLine, Printer } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { CompareDrafts, ManageEssay, RateReview } from './essay-actions';
import { EssayEditor } from './essay-editor';
import { EssayTutor, GuidanceList } from './essay-tutor';
import { panel, primary, reviewUrl, scaleName, secondary, type EssayResult, type Issue, type Previous } from './essay-types';

function meaningMarkers(text: string) {
    return (
        text
            .toLowerCase()
            .match(/\d+(?:[.,]\d+)*%?|n['’]t\b|\b(?:cannot|no|not|never|without|must|shall|should|will|would|could|can|may|might)\b/g)
            ?.join(' ') ?? ''
    );
}

function Notes({ title, items }: { title: string; items?: string[] }) {
    if (!items?.length) return null;
    return (
        <section className="space-y-2">
            <h3 className="font-semibold">{title}</h3>
            <ul className="list-disc space-y-2 pl-5 text-sm leading-6 marker:text-blue-500">
                {items.map((text, i) => (
                    <li key={i}>{text}</li>
                ))}
            </ul>
        </section>
    );
}

// LanguageTool and JavaScript both index UTF-16 code units. Never guess a position in older reports.
function positioned(issue: Issue, content: string): issue is Issue & { offset: number; length: number } {
    const { offset, length, text } = issue;
    return (
        offset !== undefined &&
        length !== undefined &&
        offset >= 0 &&
        length >= 0 &&
        offset + length <= content.length &&
        content.slice(offset, offset + length) === text
    );
}
const topics = ['Overview', 'Grammar', 'Vocabulary', 'Structure', 'AI tutor'];
export function EssayReport({ essay, previous }: { essay: EssayResult; previous?: Previous | null }) {
    const { analysis, content } = essay;
    const { rubric, cefr, grammar, vocabulary, structure, task_review } = analysis;
    const issues = grammar?.issues ?? [];
    const [topic, setTopic] = useState('Overview');
    const [revision, setRevision] = useState<string | null>(null);
    const [edits, setEdits] = useState<Record<number, string>>({});
    const [active, setActive] = useState<number | null>(null);
    const marks: ReactNode[] = [];
    let draft = '',
        cursor = 0;
    const editable = new Set<number>();
    function showIssue(i: number) {
        setTopic('Grammar');
        setActive(i);
        requestAnimationFrame(() => document.getElementById('issue-' + i)?.focus());
    }
    for (const { issue, i } of issues.map((issue, i) => ({ issue, i })).sort((a, b) => (a.issue.offset ?? 0) - (b.issue.offset ?? 0))) {
        if (!positioned(issue, content) || issue.offset < cursor) continue;
        editable.add(i);
        const before = content.slice(cursor, issue.offset);
        const corrected = i in edits;
        const label = corrected ? edits[i] : (issue.text ?? '');
        draft += before + label;
        marks.push(
            before,
            <button
                key={i}
                type="button"
                aria-label={'Correction ' + (i + 1) + ': ' + issue.message}
                onClick={() => showIssue(i)}
                className={
                    'rounded px-0.5 text-left underline decoration-dotted underline-offset-4 ' +
                    (corrected
                        ? 'bg-emerald-100 text-emerald-950'
                        : issue.type === 'misspelling'
                          ? 'bg-amber-100 text-amber-950'
                          : 'bg-rose-100 text-rose-950') +
                    (i === active ? ' ring-2 ring-blue-500' : '')
                }
            >
                {label || '↥'}
            </button>,
        );
        cursor = issue.offset + issue.length;
    }
    draft += content.slice(cursor);
    marks.push(content.slice(cursor));
    const changes = Object.keys(edits).length;
    const diff = essay.score - (previous?.score ?? 0);
    const visible = (name: string) => (topic === name ? 'space-y-5' : 'hidden print:block print:space-y-4');
    const revise = () => {
        setRevision(draft);
        window.scrollTo(0, 0);
    };
    const reviseButton = (
        <button className={primary} onClick={revise}>
            <PencilLine size={16} />
            Revise essay{changes > 0 ? ' (' + changes + ' edits)' : ''}
        </button>
    );
    return (
        <article className="essay-report space-y-5 [overflow-wrap:anywhere]">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <p className="hidden print:block">InstaFeedback AI · Essay review</p>
                    <h2 className="text-2xl font-semibold">{essay.title}</h2>
                    <p className="text-muted-foreground mt-1 text-sm">
                        {essay.created_at} · {essay.word_count} words · {essay.sentence_count} sentences
                        {essay.review_ms ? ' · Reviewed in ' + Math.ceil(essay.review_ms / 1000) + 's' : ''}
                    </p>
                </div>
                <div className="flex flex-wrap gap-2 max-sm:w-full print:hidden max-sm:[&>*]:w-full">
                    {revision === null && reviseButton}
                    <button className={secondary} onClick={() => window.print()}>
                        <Printer size={16} />
                        Print / Save as PDF
                    </button>
                </div>
            </div>
            {revision === null && <ManageEssay essay={essay} />}
            {revision !== null && (
                <div className="print:hidden">
                    <h2 className="mb-3 text-xl font-semibold">New revision</h2>
                    <EssayEditor original={essay} initial={revision} onCancel={() => setRevision(null)} />
                    <h2 className="mt-6 text-xl font-semibold">Original review</h2>
                </div>
            )}
            <section className={panel}>
                <div className="flex flex-wrap items-center gap-6">
                    <div>
                        <p className="text-muted-foreground text-sm">{scaleName(essay.score_max)}</p>
                        <p className="text-4xl font-semibold">
                            {essay.score}
                            <span className="text-muted-foreground text-xl"> / {essay.score_max}</span>
                        </p>
                    </div>
                    {rubric &&
                        Object.values(rubric.components).map((c) => (
                            <div key={c.name} className="min-w-36 flex-1">
                                <div className="mb-2 flex justify-between gap-2 text-sm">
                                    <span>{c.name}</span>
                                    <strong>
                                        {c.score}/{c.maximum}
                                    </strong>
                                </div>
                                <div className="bg-muted h-2 rounded-full">
                                    <div className="h-2 rounded-full bg-blue-500" style={{ width: (c.score / c.maximum) * 100 + '%' }} />
                                </div>
                            </div>
                        ))}
                    {cefr && (
                        <div>
                            <p className="text-muted-foreground text-sm">Estimated CEFR</p>
                            <strong className="text-2xl">{cefr.level}</strong>
                        </div>
                    )}
                </div>
                {rubric && (
                    <p className="text-muted-foreground mt-4 text-sm">
                        The built-in rubric awards up to 20 marks per component.{' '}
                        {rubric.provisional
                            ? 'Task fulfilment was excluded because no question was supplied.'
                            : rubric.total_band
                              ? 'Overall band ' + rubric.total_band + '.'
                              : ''}
                    </p>
                )}
                {previous && (
                    <p className="bg-muted mt-4 rounded-lg p-3 text-sm">
                        <Link className="underline" href={reviewUrl(previous.id)}>
                            Previous draft
                        </Link>{' '}
                        · {previous.score}/{previous.score_max} ·{' '}
                        {previous.same_rubric
                            ? (diff > 0 ? '+' : '') + diff + ' marks since the previous draft'
                            : 'The task or marking scheme changed, so these scores are shown separately.'}
                    </p>
                )}
                {previous && <CompareDrafts previous={previous} essay={essay} />}
            </section>
            <div className="grid grid-cols-1 gap-5 xl:grid-cols-2 print:block">
                <section id="submitted-essay" tabIndex={-1} className={panel + ' self-start'}>
                    <a href="#review-notes" className="mb-2 inline-flex min-h-11 items-center text-sm underline xl:hidden print:hidden">
                        Jump to feedback
                    </a>
                    {essay.task && (
                        <div className="mb-5 border-b pb-4">
                            <h3 className="font-semibold">Assignment question</h3>
                            <p className="mt-2 text-sm whitespace-pre-wrap">{essay.task}</p>
                        </div>
                    )}
                    <h3 className="font-semibold print:hidden">{changes && revision === null ? 'Revision preview' : 'Submitted essay'}</h3>
                    <h3 className="hidden font-semibold print:block">Submitted essay</h3>
                    {editable.size > 0 && revision === null && (
                        <p className="text-muted-foreground mt-1 text-sm print:hidden">
                            Select an underlined passage to inspect a suggestion. Edits only affect your new draft.
                        </p>
                    )}
                    <div className="mt-4 leading-8 whitespace-pre-wrap print:hidden">{revision === null ? marks : content}</div>
                    <p className="hidden whitespace-pre-wrap print:block">{content}</p>
                    {changes > 0 && revision === null && (
                        <div className="mt-5 flex flex-wrap gap-2 print:hidden">
                            {reviseButton}
                            <button className={secondary} onClick={() => setEdits({})}>
                                Undo all
                            </button>
                        </div>
                    )}
                </section>
                <section id="review-notes" tabIndex={-1} className={panel + ' space-y-6'}>
                    <a href="#submitted-essay" className="inline-flex min-h-11 items-center text-sm underline xl:hidden print:hidden">
                        Back to essay
                    </a>
                    <label className="block text-sm font-medium sm:hidden print:hidden">
                        Feedback section
                        <select
                            className="bg-background mt-2 block min-h-11 w-full rounded-xl border px-3"
                            value={topic}
                            onChange={(event) => setTopic(event.target.value)}
                        >
                            {topics.map((name) => (
                                <option key={name} value={name}>
                                    {name}
                                    {name === 'Grammar' ? ' (' + (grammar?.issue_count ?? issues.length) + ')' : ''}
                                </option>
                            ))}
                        </select>
                    </label>
                    <div role="group" aria-label="Feedback sections" className="hidden flex-wrap gap-2 sm:flex print:hidden">
                        {topics.map((name) => (
                            <button
                                key={name}
                                className={
                                    'min-h-11 rounded-full px-3 py-2 text-sm font-medium ' +
                                    (topic === name ? 'bg-blue-600 text-white' : 'bg-muted hover:underline')
                                }
                                aria-pressed={topic === name}
                                onClick={() => setTopic(name)}
                            >
                                {name}
                                {name === 'Grammar' ? ' (' + (grammar?.issue_count ?? issues.length) + ')' : ''}
                            </button>
                        ))}
                    </div>
                    <div className={topic === 'AI tutor' ? 'print:hidden' : 'hidden'}>
                        <EssayTutor essay={essay} />
                    </div>
                    <div className={visible('Overview')}>
                        <h3 className="font-semibold">What to improve next</h3>
                        {essay.suggestions.map((tip, i) => (
                            <div key={i} className="space-y-2 text-sm leading-6">
                                {analysis.suggestion_evidence?.[i] && (
                                    <blockquote className="border-l-2 border-blue-500 pl-3 italic">“{analysis.suggestion_evidence[i]}”</blockquote>
                                )}
                                <p>{tip}</p>
                            </div>
                        ))}
                        <Notes title="Overall feedback" items={essay.feedback} />
                        {analysis.checks && (
                            <section className="rounded-xl border p-4 text-sm leading-6">
                                <h3 className="font-semibold">Feedback checks</h3>
                                <p>
                                    {analysis.checks.matched} of {analysis.checks.suggestions} suggestions include an exact excerpt from your draft.
                                    Check whether each suggestion fits your meaning.
                                </p>
                                {analysis.checks.warnings.map((w) => (
                                    <p key={w} className="mt-2 font-medium text-amber-800 dark:text-amber-300">
                                        {w}
                                    </p>
                                ))}
                            </section>
                        )}
                        <GuidanceList items={analysis.references} />
                        {rubric &&
                            Object.values(rubric.components).map((c) => <Notes key={c.name} title={c.name + ' · ' + c.band} items={[c.feedback]} />)}
                        {task_review && (
                            <Notes
                                title={
                                    'Task fulfilment · ' +
                                    task_review.status.replaceAll('_', ' ') +
                                    ' · ' +
                                    task_review.deduction +
                                    ' marks deducted from ' +
                                    task_review.base_score
                                }
                                items={task_review.feedback}
                            />
                        )}
                        {cefr && (
                            <Notes
                                title={'Estimated CEFR ' + cefr.level}
                                items={[cefr.explanation, 'This estimate applies to this essay only and is not an official certification.']}
                            />
                        )}
                    </div>
                    <div className={visible('Grammar')}>
                        <h3 className="font-semibold">Grammar and spelling</h3>
                        {!issues.length && (
                            <p className="text-sm">
                                {grammar?.issue_count === 0
                                    ? 'The checker flagged no issues. A final proofread is still worthwhile.'
                                    : 'No detailed corrections were saved with this review.'}
                            </p>
                        )}
                        {issues.map((issue, i) => (
                            <div
                                key={i}
                                tabIndex={-1}
                                id={'issue-' + i}
                                className="scroll-m-6 space-y-2 rounded-xl border p-4 text-sm focus:outline-2 focus:outline-blue-500"
                            >
                                <strong>
                                    {i + 1}. {issue.text || issue.type}
                                </strong>
                                <p>{issue.message}</p>
                                {issue.replacements?.length ? (
                                    <div className="flex flex-wrap gap-2">
                                        {issue.replacements.map((r, j) =>
                                            editable.has(i) && revision === null ? (
                                                <button
                                                    key={j}
                                                    type="button"
                                                    aria-pressed={edits[i] === r}
                                                    className="bg-muted rounded-lg px-3 py-2 font-medium aria-pressed:bg-emerald-100 aria-pressed:text-emerald-950 print:hidden"
                                                    onClick={() => {
                                                        if (positioned(issue, content)) {
                                                            const before = content.slice(Math.max(0, issue.offset - 20), issue.offset);
                                                            const after = content.slice(
                                                                issue.offset + issue.length,
                                                                issue.offset + issue.length + 20,
                                                            );
                                                            if (
                                                                meaningMarkers(before + issue.text + after) !== meaningMarkers(before + r + after) &&
                                                                !window.confirm(
                                                                    'This edit may change a number, a negative statement or the strength of your claim. Use this change?',
                                                                )
                                                            )
                                                                return;
                                                        }
                                                        setActive(i);
                                                        setEdits({ ...edits, [i]: r });
                                                    }}
                                                >
                                                    Use {r || 'deletion'}
                                                </button>
                                            ) : null,
                                        )}
                                        <span className={editable.has(i) && revision === null ? 'hidden print:block' : ''}>
                                            Suggestions: {issue.replacements.map((r) => r || 'delete').join(', ')}
                                        </span>
                                        {i in edits && revision === null && (
                                            <button
                                                className="underline print:hidden"
                                                onClick={() => {
                                                    const remaining = { ...edits };
                                                    delete remaining[i];
                                                    setEdits(remaining);
                                                }}
                                            >
                                                Undo
                                            </button>
                                        )}
                                    </div>
                                ) : null}
                            </div>
                        ))}
                        {revision === null && changes > 0 && <div className="print:hidden">{reviseButton}</div>}
                    </div>
                    <div className={visible('Vocabulary')}>
                        <Notes
                            title="Vocabulary"
                            items={
                                vocabulary?.feedback?.length
                                    ? vocabulary.feedback
                                    : [
                                          vocabulary?.unique_words != null
                                              ? vocabulary.unique_words + ' unique words.'
                                              : 'No vocabulary notes available.',
                                          ...(vocabulary?.repeated_words?.length
                                              ? ['Repeated words include ' + vocabulary.repeated_words.join(', ') + '.']
                                              : []),
                                      ]
                            }
                        />
                    </div>
                    <div className={visible('Structure')}>
                        <Notes
                            title="Structure"
                            items={
                                structure?.feedback?.length
                                    ? structure.feedback
                                    : structure?.issues?.length
                                      ? structure.issues
                                      : [
                                            structure?.paragraph_count != null
                                                ? structure.paragraph_count + ' paragraphs.'
                                                : 'No structure notes available.',
                                        ]
                            }
                        />
                    </div>
                </section>
            </div>
            <RateReview essay={essay} />
        </article>
    );
}
