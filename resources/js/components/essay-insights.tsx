import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { panel, reviewUrl, secondary } from './essay-types';
import { WritingQuiz, type Quiz } from './writing-quiz';

export type Run = { id: number; state: 'checking' | 'assessing' | 'queued' | 'failed'; stale: boolean; title: string };
const steps = {
    checking: 'Checking grammar',
    assessing: 'Preparing feedback',
    queued: 'Waiting for review',
    failed: 'Review interrupted. Your draft is stored for retry.',
};
export function ReviewQueue({ runs }: { runs: Run[] }) {
    const { requireBackgroundReview } = usePage().props;
    const [retryError, setRetryError] = useState('');
    function retry(id: number, immediate: boolean) {
        setRetryError('');
        setImmediate(id);
        router.post(
            route('reviews.retry', id),
            { immediate },
            { onError: (errors) => setRetryError(errors.retry ?? 'Unable to retry this review.'), onFinish: () => setImmediate(null) },
        );
    }
    const [immediate, setImmediate] = useState<number | null>(null);
    const pending = immediate === null && runs.some((run) => run.state !== 'failed');
    useEffect(() => {
        if (!pending) return;
        const timer = setInterval(() => {
            if (document.visibilityState === 'visible') router.reload({ only: ['runs', 'essays', 'pagination', 'insights', 'dashboardSummary'] });
        }, 5000);
        return () => clearInterval(timer);
    }, [pending]);
    if (!runs.length) return null;
    return (
        <section className={panel + ' print:hidden'}>
            <h2 className="text-lg font-semibold">Background reviews</h2>
            {retryError && (
                <p role="alert" className="mt-2 text-sm text-red-700 dark:text-red-300">
                    {retryError}
                </p>
            )}
            {runs.map((run) => (
                <div key={run.id} className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t pt-3 text-sm">
                    <div className="min-w-0 break-words">
                        <strong>{run.title}</strong>
                        <p role="status">{immediate === run.id ? 'Reviewing now. Keep this page open.' : steps[run.state]}</p>
                        {run.stale && run.state !== 'failed' && <p>This is taking longer than usual. Check that the review worker is running.</p>}
                    </div>
                    <fieldset disabled={immediate !== null} className="flex min-w-0 flex-wrap gap-2">
                        {!requireBackgroundReview && (run.state === 'queued' || run.state === 'failed') && (
                            <button className={secondary} onClick={() => retry(run.id, true)}>
                                Review here now
                            </button>
                        )}
                        {run.state === 'failed' && (
                            <button className={secondary} onClick={() => retry(run.id, false)}>
                                Retry
                            </button>
                        )}
                        <button
                            className="underline"
                            onClick={() => {
                                if (confirm('Discard this submission and its saved draft?')) router.delete(route('reviews.cancel', run.id));
                            }}
                        >
                            Discard
                        </button>
                    </fieldset>
                </div>
            ))}
        </section>
    );
}

export type Insights = {
    practice: Quiz;
    history: { id: number; date: string; rate: number }[];
    components: { name: string; mean: number }[];
    patterns: {
        rule: string;
        label: string;
        reviews: number;
        rates: number[];
        exercise: string;
        example: { id: number; text: string; message: string; replacement?: string };
    }[];
};
export function WritingPractice({ insights }: { insights: Insights }) {
    const { history, patterns, components } = insights;
    if (!history.length) return <WritingQuiz quiz={insights.practice} />;
    return (
        <>
            <section className={panel + ' space-y-5'}>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-xl font-semibold">Your practice plan</h2>
                    <a href="#practice" className={secondary}>
                        Start practice
                    </a>
                </div>
                <p className="text-muted-foreground text-sm">
                    Based on {history.length} recent {history.length === 1 ? 'review' : 'reviews'} on this scale. Flags are possible issues per 100
                    words. Select any count to open that essay.
                </p>
                <div className="grid gap-4 sm:grid-cols-3">
                    {components.map((c) => (
                        <div key={c.name}>
                            <div className="flex justify-between gap-2 text-sm">
                                <span>{c.name}</span>
                                <strong>{c.mean}/20</strong>
                            </div>
                            <div className="bg-muted mt-2 h-2 rounded-full">
                                <div className="h-full rounded-full bg-teal-500" style={{ width: c.mean * 5 + '%' }} />
                            </div>
                        </div>
                    ))}
                </div>
                <div className="overflow-x-auto">
                    <table className="w-full border-separate border-spacing-1 text-sm">
                        <caption className="sr-only">Grammar flags per 100 words, oldest to newest</caption>
                        <thead>
                            <tr>
                                <th scope="col" className="text-left">
                                    Flags / 100 words
                                </th>
                                {history.map((h, i) => (
                                    <th key={h.id} scope="col" className="min-w-16">
                                        {h.date}
                                        <span className="block text-xs font-normal">#{i + 1}</span>
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {[{ rule: 'total', label: 'All flags', rates: history.map((h) => h.rate) }, ...patterns].map((row) => (
                                <tr key={row.rule}>
                                    <th className="text-left font-medium" scope="row">
                                        {row.label}
                                    </th>
                                    {row.rates.map((rate, i) => (
                                        <td key={history[i].id}>
                                            <Link
                                                href={reviewUrl(history[i].id)}
                                                className={
                                                    'block rounded-lg p-2 text-center tabular-nums hover:underline ' +
                                                    (rate === 0
                                                        ? 'bg-muted'
                                                        : rate < 2
                                                          ? 'bg-sky-100 text-sky-950'
                                                          : rate < 5
                                                            ? 'bg-blue-200 text-blue-950'
                                                            : 'bg-blue-700 text-white')
                                                }
                                            >
                                                {rate}
                                            </Link>
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!patterns.length && (
                    <p className="text-sm">When the same rule is flagged in two or more reviews, you’ll see a practice exercise here.</p>
                )}
                <div className="grid gap-4 lg:grid-cols-3">
                    {patterns.map((p, i) => (
                        <article key={p.rule} className="space-y-3 rounded-xl border p-4 text-sm leading-6 [overflow-wrap:anywhere]">
                            <h3 className="font-semibold">
                                {i + 1}. {p.label}
                            </h3>
                            <p className="text-muted-foreground text-xs">
                                {p.rule} · {p.reviews} reviews
                            </p>
                            <blockquote className="border-l-2 border-blue-500 pl-3">
                                {p.example.text && (
                                    <strong>
                                        {p.example.text}
                                        {p.example.replacement ? ' → ' + p.example.replacement : ''}
                                    </strong>
                                )}
                                <p>{p.example.message}</p>
                            </blockquote>
                            <p>{p.exercise}</p>
                            <Link className="underline" href={reviewUrl(p.example.id)}>
                                View in context
                            </Link>
                        </article>
                    ))}
                </div>
            </section>
            <WritingQuiz quiz={insights.practice} />
        </>
    );
}
