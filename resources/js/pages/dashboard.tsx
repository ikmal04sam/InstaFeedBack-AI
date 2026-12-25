import { EssayEditor } from '@/components/essay-editor';
import { ReviewQueue, WritingPractice, type Insights, type Run } from '@/components/essay-insights';
import { EssayReport } from '@/components/essay-report';
import {
    field,
    newEssay,
    panel,
    primary,
    reviewUrl,
    scaleName,
    secondary,
    type EssayResult,
    type EssayRow,
    type Previous,
} from '@/components/essay-types';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Plus, Search } from 'lucide-react';
import { useState } from 'react';

type Filters = { q?: string; date?: string; scale?: string; minimum?: string };
type Pagination = { page: number; last: number; total: number };
type Summary = {
    scale: number | null;
    scales: number[];
    total_essays: number;
    average_score: number | null;
    best_score: number | null;
    latest_score: number | null;
    progress_change: number;
    progress_label: string;
    score_history: EssayRow[];
};
type Props = {
    runs: Run[];
    insights: Insights | null;
    essays: EssayRow[];
    dashboardSummary: Summary;
    selectedEssay: EssayResult | null;
    previousEssay: Previous | null;
    filters: Filters;
    pagination: Pagination;
};
const historyUrl = (filters: Filters = {}, page = 1, essay?: number) => route('dashboard', { section: 'history', ...filters, page, essay });

function Progress({ summary: s }: { summary: Summary }) {
    const points = s.score_history;
    const [selected, select] = useState(points.length - 1);
    const point = points[selected];
    if (!point)
        return (
            <section className={panel}>
                <h2 className="text-xl font-semibold">Start your writing history</h2>
                <p className="text-muted-foreground mt-2">
                    Review an essay to see your first score. Your next review on the same scale will show how your score changed.
                </p>
            </section>
        );
    return (
        <section className={panel}>
            <div className="flex flex-wrap items-center justify-between gap-4">
                <h2 className="text-xl font-semibold">Writing progress</h2>
                <div className="flex flex-wrap gap-2">
                    {s.scales.map((scale) => (
                        <Link
                            key={scale}
                            href={route('dashboard', { scale })}
                            aria-current={scale === s.scale ? 'page' : undefined}
                            className="bg-muted rounded-full px-4 py-2 text-sm aria-[current=page]:bg-blue-600 aria-[current=page]:text-white"
                        >
                            {scaleName(scale)} /{scale}
                        </Link>
                    ))}
                </div>
            </div>
            <p className="text-muted-foreground mt-2 text-sm">Each marking scale has its own history. Select a bar to inspect a review.</p>
            <div className="my-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
                {[
                    ['Reviews', s.total_essays],
                    ['Average', s.average_score + '%'],
                    ['Best', s.best_score + '%'],
                    ['Latest', s.latest_score + '%'],
                ].map(([name, value]) => (
                    <div className="bg-muted/60 rounded-xl p-4" key={name}>
                        <p className="text-muted-foreground text-sm">{name}</p>
                        <strong className="text-2xl">{value}</strong>
                    </div>
                ))}
            </div>
            <div className="flex flex-wrap justify-between gap-2 text-sm">
                <strong>
                    Last {points.length} {points.length === 1 ? 'review' : 'reviews'}
                </strong>
                <span>
                    {points.length === 1
                        ? 'Add another review to compare'
                        : s.progress_label + ' · ' + (s.progress_change > 0 ? '+' : '') + s.progress_change + ' percentage points'}
                </span>
            </div>
            <div className="my-4 flex h-44 items-end justify-around gap-1 border-b bg-[linear-gradient(to_top,transparent_49%,var(--border)_50%,transparent_51%)]">
                {points.map((item, i) => (
                    <button
                        key={item.id}
                        type="button"
                        onClick={() => select(i)}
                        aria-label={item.created_at + ' · ' + item.score + ' out of ' + item.score_max}
                        aria-pressed={i === selected}
                        className="group hover:bg-muted flex h-full max-w-20 min-w-0 flex-1 flex-col items-center justify-end gap-1 rounded-t-lg"
                    >
                        <span className="text-xs">{item.score}</span>
                        <span
                            className="min-h-1 w-3/4 rounded-t-md bg-blue-300 group-aria-pressed:bg-blue-600"
                            style={{ height: item.score_percentage * 0.8 + '%' }}
                        />
                    </button>
                ))}
            </div>
            <Link href={reviewUrl(point.id)} className="flex flex-wrap items-center justify-between gap-2 text-sm hover:underline">
                <span aria-live="polite">
                    {point.created_at} · {point.score}/{point.score_max} ({point.score_percentage}%)
                </span>
                <span className="inline-flex items-center gap-1 font-semibold">
                    Open review <ArrowRight size={15} />
                </span>
            </Link>
        </section>
    );
}
function HistoryFilters({ filters }: { filters: Filters }) {
    return (
        <form action={route('dashboard')} method="get" className={panel + ' grid items-end gap-4 text-sm sm:grid-cols-2 xl:grid-cols-4'}>
            <input type="hidden" name="section" value="history" />
            <label>
                Search
                <input
                    name="q"
                    type="search"
                    maxLength={120}
                    className={field + ' mt-2'}
                    placeholder="Title, essay or question"
                    defaultValue={filters.q ?? ''}
                />
            </label>
            <label>
                Review date
                <input type="date" name="date" className={field + ' mt-2'} defaultValue={filters.date ?? ''} />
            </label>
            <label>
                Marking scale
                <select name="scale" className={field + ' mt-2'} defaultValue={filters.scale ?? ''}>
                    <option value="">All scales</option>
                    {[60, 40, 100].map((scale) => (
                        <option key={scale} value={scale}>
                            {scaleName(scale)} /{scale}
                        </option>
                    ))}
                </select>
            </label>
            <label>
                Minimum score (%)
                <input
                    type="number"
                    min="0"
                    max="100"
                    name="minimum"
                    className={field + ' mt-2'}
                    defaultValue={filters.minimum ?? ''}
                    placeholder="0–100"
                />
            </label>
            <div className="flex items-center gap-4 sm:col-span-2">
                <button type="submit" className={primary}>
                    <Search size={16} />
                    Search reviews
                </button>
                <Link className="underline" href={historyUrl()}>
                    Clear filters
                </Link>
            </div>
        </form>
    );
}
export default function Dashboard({ runs, insights, essays, selectedEssay, previousEssay, dashboardSummary, filters, pagination }: Props) {
    const { url } = usePage();
    const query = new URLSearchParams(url.split('?')[1]);
    const history = query.get('section') === 'history';
    const editor = query.get('section') === 'essay-review';
    const report = (history || editor) && query.has('essay') ? selectedEssay : null;
    const title = report ? 'Essay review' : history ? 'Review history' : editor ? 'New essay' : 'Dashboard';
    return (
        <AppLayout breadcrumbs={[{ title: 'Dashboard', href: route('dashboard') }, ...(history || editor ? [{ title, href: url }] : [])]}>
            <Head title={title} />
            <div className="mx-auto w-full max-w-7xl space-y-5 p-4 sm:p-6">
                <header className="writing-backdrop flex flex-wrap items-center justify-between gap-4 rounded-2xl p-6 text-white sm:p-8 print:hidden">
                    <h1 className="text-3xl font-semibold tracking-tight">{title}</h1>
                    <div className="flex flex-wrap items-center gap-4">
                        {report && (
                            <Link className="text-sm underline" href={history ? historyUrl(filters, pagination.page) : historyUrl()}>
                                Review history
                            </Link>
                        )}
                        {(!editor || report) && (
                            <Link className={primary} href={newEssay()}>
                                <Plus size={16} />
                                New essay
                            </Link>
                        )}
                    </div>
                </header>
                <ReviewQueue runs={runs} />
                {report ? (
                    <EssayReport key={report.id} essay={report} previous={previousEssay} />
                ) : editor ? (
                    <div className="grid items-start gap-5 lg:grid-cols-[2fr_1fr]">
                        <EssayEditor />
                        <aside className={panel + ' space-y-4 text-sm leading-6'}>
                            <h2 className="text-xl font-semibold">How scoring works</h2>
                            <p>
                                <strong>Language · 20 marks</strong>
                                <br />
                                Grammar, vocabulary and sentence control.
                            </p>
                            <p>
                                <strong>Organisation · 20 marks</strong>
                                <br />
                                Paragraphs, transitions and the flow of ideas.
                            </p>
                            <p>
                                <strong>Task fulfilment · 20 marks</strong>
                                <br />
                                How well you answer the assignment question. Include it for a full review.
                            </p>
                            <p className="text-muted-foreground border-t pt-4">Submitted essays and feedback are saved in your review history.</p>
                        </aside>
                    </div>
                ) : (
                    <>
                        {history ? (
                            <HistoryFilters filters={filters} />
                        ) : (
                            <Progress key={String(dashboardSummary.scale) + '-' + dashboardSummary.total_essays} summary={dashboardSummary} />
                        )}
                        {!history && insights && <WritingPractice insights={insights} />}
                        {(history || essays.length > 0) && (
                            <section className={panel}>
                                <div className="mb-3 flex items-center justify-between">
                                    <h2 className="text-xl font-semibold">
                                        {history ? 'Saved reviews (' + pagination.total + ')' : 'Recent reviews'}
                                    </h2>
                                    {!history && (
                                        <Link className="text-sm underline" href={historyUrl()}>
                                            View all
                                        </Link>
                                    )}
                                </div>
                                {!essays.length && (
                                    <p className="text-muted-foreground text-sm">No reviews found. Try clearing filters or submitting a new essay.</p>
                                )}
                                {essays.map((row) => (
                                    <Link
                                        key={row.id}
                                        className="hover:bg-muted/50 flex items-center justify-between gap-3 border-t py-4"
                                        href={historyUrl(history ? filters : {}, history ? pagination.page : 1, row.id)}
                                    >
                                        <div className="min-w-0">
                                            <h3 className="truncate font-semibold">{row.title}</h3>
                                            <p className="text-muted-foreground my-1 truncate text-sm">{row.excerpt}</p>
                                            <p className="text-muted-foreground text-xs">
                                                {row.created_at} · {row.word_count} words
                                            </p>
                                        </div>
                                        <div className="shrink-0 text-right">
                                            <strong>
                                                {row.score}/{row.score_max}
                                            </strong>
                                            <p className="text-muted-foreground text-xs">{row.score_percentage}%</p>
                                        </div>
                                    </Link>
                                ))}
                                {history && pagination.last > 1 && (
                                    <nav aria-label="Review pages" className="flex flex-wrap items-center justify-center gap-3 text-sm">
                                        {pagination.page > 1 && (
                                            <Link className={secondary} href={historyUrl(filters, pagination.page - 1)}>
                                                Previous
                                            </Link>
                                        )}
                                        Page {pagination.page} of {pagination.last}
                                        {pagination.page < pagination.last && (
                                            <Link className={secondary} href={historyUrl(filters, pagination.page + 1)}>
                                                Next
                                            </Link>
                                        )}
                                    </nav>
                                )}
                            </section>
                        )}
                    </>
                )}
            </div>
        </AppLayout>
    );
}
