import { panel, primary, secondary } from '@/components/essay-types';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
import { Download, RefreshCw } from 'lucide-react';
import { useState } from 'react';

type Counts = Record<
    | 'registrations'
    | 'saved_reviews'
    | 'foreground'
    | 'background'
    | 'completed'
    | 'completed_ms'
    | 'rated_reviews'
    | 'rating_sum'
    | 'grammar'
    | 'retrieval'
    | 'service'
    | 'validation'
    | 'unexpected'
    | 'with_warnings'
    | 'cache_hits',
    number
>;
type ProfileStats = { rho: number | null; median_ms: number | null; under_minute: number; failed: number };
type Report = {
    brief?: { paired: number; brief: ProfileStats } | null;
    comparison?: { paired: number; total: number; original: ProfileStats; focused: ProfileStats } | null;
    ellipse?: { processed: number; ready: boolean; rho: number | null; paired: number | null } | null;
    days: number;
    users: number;
    essays: number;
    daily: (Counts & { date: string })[];
    totals: Counts;
    ratings: Record<number, number>;
    queue: Record<string, number>;
    as_of: string;
    since: string | null;
};
type Health = {
    flask: string;
    ollama: string;
    language_tool: string;
    chroma: string;
    grader: string;
    embedding: string;
    model: string;
    passages: number | null;
    checked: string;
};
function list(rows: [string, string | number][]) {
    return (
        <dl className="mt-3 divide-y">
            {rows.map(([label, value]) => (
                <div key={label} className="flex justify-between gap-3 py-2 text-sm">
                    <dt className="break-words">{label}</dt>
                    <dd className="font-semibold tabular-nums">{value}</dd>
                </div>
            ))}
        </dl>
    );
}
type Backup = { count: number; days: number; latest: string | null; state: 'current' | 'overdue' | 'missing' | 'failed' };
export default function Administration({ report, health, backup }: { report: Report; health?: Health; backup: Backup }) {
    const [busy, setBusy] = useState(false);
    const { days, daily, totals: t, queue } = report;
    const attempts = t.foreground + t.background;
    const peak = Math.max(1, ...daily.map((d) => d.saved_reviews));
    const services: [string, string][] = health
        ? [
              ['Flask', health.flask],
              ['LanguageTool', health.language_tool],
              ['Ollama', health.ollama],
              ['Grader · ' + health.model, health.grader],
              ['Embedding model', health.embedding],
              ['ChromaDB' + (health.passages === null ? '' : ' · ' + health.passages + ' passages'), health.chroma],
          ]
        : [];
    return (
        <AppLayout breadcrumbs={[{ title: 'Administration', href: route('admin.index') }]}>
            <Head title="Administration" />
            <div className="mx-auto w-full max-w-7xl space-y-5 p-4 sm:p-6">
                <header className="writing-backdrop flex flex-wrap items-center justify-between gap-4 rounded-2xl p-6 text-white sm:p-8">
                    <div>
                        <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">Administration</h1>
                        <p className="mt-2 text-sm">Updated {report.as_of} MYT</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-3">
                        <Link className="underline" href={route('admin.uat')}>
                            UAT results
                        </Link>
                        <a className={primary} href={route('admin.export', { days })}>
                            <Download size={16} />
                            Export {days} days as CSV
                        </a>
                    </div>
                </header>
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <nav aria-label="Reporting period" className="flex flex-wrap gap-1">
                        {[7, 30, 90].map((n) => (
                            <Link
                                key={n}
                                href={route('admin.index', { days: n })}
                                aria-current={days === n ? 'page' : undefined}
                                className={days === n ? primary : secondary}
                            >
                                {n} days
                            </Link>
                        ))}
                    </nav>
                    <button
                        className={secondary}
                        disabled={busy}
                        onClick={() => {
                            setBusy(true);
                            router.reload({ only: ['report', 'health', 'backup'], onFinish: () => setBusy(false) });
                        }}
                    >
                        <RefreshCw size={15} />
                        {busy ? 'Refreshing…' : 'Refresh'}
                    </button>
                </div>
                <section className={panel + ' flex flex-wrap items-center justify-between gap-3'}>
                    <div>
                        <h2 className="text-lg font-semibold">Database backups</h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {backup.latest ? 'Last encrypted backup on ' + backup.latest + ' MYT' : 'No local backup found'}
                        </p>
                        <p className="text-muted-foreground text-sm">
                            {backup.count} {backup.count === 1 ? 'archive' : 'archives'} · {backup.days}-day retention
                        </p>
                    </div>
                    <span
                        role="status"
                        className={
                            backup.state === 'current'
                                ? 'font-semibold text-emerald-700 dark:text-emerald-400'
                                : 'font-semibold text-amber-700 dark:text-amber-400'
                        }
                    >
                        {{ current: 'Up to date', overdue: 'Backup overdue', missing: 'Backup needed', failed: 'Last backup failed' }[backup.state]}
                    </span>
                </section>
                <div className="grid grid-cols-2 gap-2 sm:gap-3 lg:grid-cols-4">
                    {[
                        ['Registered users', report.users, 'All time'],
                        ['Saved reviews', report.essays, 'All time'],
                        ['Completion rate', attempts ? ((100 * t.completed) / attempts).toFixed(1) + '%' : '—', attempts + ' attempts'],
                        [
                            'Mean grading time',
                            t.completed ? (t.completed_ms / t.completed / 1000).toFixed(1) + ' s' : '—',
                            t.completed + ' completed',
                        ],
                    ].map(([label, value, note]) => (
                        <section key={label} className={panel + ' [overflow-wrap:anywhere] max-sm:p-3'}>
                            <h2 className="text-sm font-medium">{label}</h2>
                            <p className="my-2 text-xl font-semibold tabular-nums sm:text-2xl">{value}</p>
                            <p className="text-muted-foreground text-xs">{note}</p>
                        </section>
                    ))}
                </div>
                <div className="grid gap-5 lg:grid-cols-2">
                    <section className={panel}>
                        <h2 className="text-lg font-semibold">Writing activity</h2>
                        <p className="mt-1 text-sm">
                            {t.saved_reviews} saved reviews and {t.registrations} new users in {days} days
                        </p>
                        <div aria-hidden="true" className="mt-6 flex h-32 items-end gap-px border-b">
                            {daily.map((d) => (
                                <div
                                    key={d.date}
                                    className="flex-1 rounded-t-sm bg-blue-500"
                                    title={d.date + ' · ' + d.saved_reviews + ' reviews'}
                                    style={{ height: (100 * d.saved_reviews) / peak + '%' }}
                                />
                            ))}
                        </div>
                        <div className="mt-2 flex justify-between text-xs">
                            <span>{daily[0].date}</span>
                            <span>Saved reviews</span>
                            <span>{daily[daily.length - 1].date}</span>
                        </div>
                        <details className="mt-5 text-sm">
                            <summary className="cursor-pointer font-medium">Daily counts in Malaysia time</summary>
                            <div className="mt-2 max-h-64 overflow-auto">
                                <table className="w-full text-right tabular-nums">
                                    <thead>
                                        <tr>
                                            <th className="text-left">Date</th>
                                            <th>New users</th>
                                            <th>Saved</th>
                                            <th>Attempts</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {daily.map((d) => (
                                            <tr key={d.date} className="border-t">
                                                <th className="py-2 text-left font-normal whitespace-nowrap">{d.date}</th>
                                                <td>{d.registrations}</td>
                                                <td>{d.saved_reviews}</td>
                                                <td>{d.foreground + d.background}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    </section>
                    <section className={panel} aria-live="polite">
                        <h2 className="text-lg font-semibold">Service health</h2>
                        {health ? (
                            <>
                                <p className="text-muted-foreground text-sm">Checked at {health.checked} MYT</p>
                                {services.map(([label, status]) => (
                                    <div key={label} className="mt-3 flex items-center justify-between gap-2 text-sm">
                                        <span className="break-all">{label}</span>
                                        <span
                                            className={
                                                'rounded-full px-3 py-1 text-xs font-semibold capitalize ' +
                                                (['installed', 'online'].includes(status)
                                                    ? 'bg-emerald-100 text-emerald-900'
                                                    : status === 'unknown'
                                                      ? 'bg-muted'
                                                      : 'bg-amber-100 text-amber-950')
                                            }
                                        >
                                            {status}
                                        </span>
                                    </div>
                                ))}
                                {health.flask !== 'online' && (
                                    <p className="mt-3 text-sm">
                                        Check the Flask process, API key and status endpoint before interpreting other services.
                                    </p>
                                )}
                            </>
                        ) : (
                            <p>Checking local services…</p>
                        )}
                    </section>
                    <section className={panel}>
                        <h2 className="text-lg font-semibold">Grading attempts</h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {report.since
                                ? 'Only monitored attempts are counted. Times exclude queue delays.'
                                : 'No attempts recorded since monitoring began.'}
                        </p>
                        {list([
                            ['Foreground', t.foreground],
                            ['Background', t.background],
                            ['Completed with warnings', t.with_warnings],
                            ['Guidance cache hits', t.cache_hits],
                        ])}
                        <h3 className="mt-4 font-semibold">Failures · {attempts - t.completed}</h3>
                        {list([
                            ['Grammar check', t.grammar],
                            ['Guidance retrieval', t.retrieval],
                            ['Service connection', t.service],
                            ['Response validation', t.validation],
                            ['Unexpected', t.unexpected],
                        ])}
                    </section>
                    <section className={panel}>
                        <h2 className="text-lg font-semibold">Student ratings</h2>
                        <p className="mt-1 text-sm">
                            {t.rated_reviews
                                ? (t.rating_sum / t.rated_reviews).toFixed(2) + ' / 5 across ' + t.rated_reviews + ' rated reviews'
                                : 'No ratings for reviews saved in this period.'}
                        </p>
                        {[5, 4, 3, 2, 1].map((n) => (
                            <div className="mt-3 flex items-center gap-3 text-sm" key={n}>
                                <span className="w-12">{n} ★</span>
                                <div className="bg-muted h-2 flex-1 rounded-full">
                                    <div
                                        className="h-full rounded-full bg-blue-500"
                                        style={{ width: (100 * (report.ratings[n] ?? 0)) / (t.rated_reviews || 1) + '%' }}
                                    />
                                </div>
                                {report.ratings[n] ?? 0}
                            </div>
                        ))}
                        <h2 className="mt-7 text-lg font-semibold">Background jobs · current</h2>
                        {list([
                            ['Waiting', queue.waiting],
                            ['Running', queue.running],
                            ['Failed records', queue.failed],
                        ])}
                    </section>
                </div>
                {report.ellipse && (
                    <section className={panel}>
                        <h2 className="text-lg font-semibold">ELLIPSE research pilot</h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Independent study of 30 essays across three proficiency groups. Dashboard dates do not affect this comparison.
                        </p>
                        {report.ellipse.ready ? (
                            <>
                                <p className="my-4 font-medium">
                                    Spearman’s ρ {report.ellipse.rho?.toFixed(3) ?? 'undefined'} · {report.ellipse.paired} of 30 paired essays
                                </p>
                                <p className="mb-4 text-sm">
                                    This measures how similarly the two systems rank essays on different scales. It cannot establish MUET scoring
                                    accuracy.
                                </p>
                                <div className="flex flex-wrap gap-3">
                                    <a
                                        className={primary}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        href={route('admin.ellipse', { format: 'html' })}
                                    >
                                        View charts and results
                                    </a>
                                    {['csv', 'json'].map((format) => (
                                        <a key={format} className={secondary} href={route('admin.ellipse', { format })}>
                                            <Download size={16} />
                                            Download {format.toUpperCase()}
                                        </a>
                                    ))}
                                </div>
                            </>
                        ) : (
                            <div className="mt-4">
                                <p role="status">{report.ellipse.processed} of 30 cases processed. Refresh to check for new results.</p>
                                <progress
                                    className="mt-2 w-full accent-blue-600"
                                    value={report.ellipse.processed}
                                    max={30}
                                    aria-label="Pilot cases processed"
                                />
                            </div>
                        )}
                    </section>
                )}
                {report.comparison && (
                    <section className={panel}>
                        <h2 className="text-lg font-semibold">Grading comparison</h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            {report.comparison.paired} of {report.comparison.total} new essays received both scores. Higher Spearman correlation means
                            closer agreement in rank with the human ratings.
                        </p>
                        <div className="my-5 grid gap-4 sm:grid-cols-2">
                            {[report.comparison.original, report.comparison.focused].map((profile, i) => (
                                <div key={i} className="rounded-xl border p-4">
                                    <h3 className="font-semibold">{i === 0 ? 'Original' : 'Focused'}</h3>
                                    {list([
                                        ['Spearman’s ρ', profile.rho?.toFixed(3) ?? 'Undefined'],
                                        ['Median grading time', profile.median_ms === null ? '—' : (profile.median_ms / 1000).toFixed(1) + ' s'],
                                        ['Under 60 seconds', profile.under_minute],
                                        ['Failed assessments', profile.failed],
                                    ])}
                                </div>
                            ))}
                        </div>
                        <div className="flex flex-wrap gap-3">
                            <a className={primary} target="_blank" rel="noopener noreferrer" href={route('admin.comparison', { format: 'html' })}>
                                View paired results
                            </a>
                            {['csv', 'json'].map((format) => (
                                <a key={format} className={secondary} href={route('admin.comparison', { format })}>
                                    <Download size={16} />
                                    Download {format.toUpperCase()}
                                </a>
                            ))}
                        </div>
                    </section>
                )}
                {report.brief && (
                    <section className={panel}>
                        <h2 className="text-lg font-semibold">Brief feedback follow-up</h2>
                        <p className="text-muted-foreground mt-1 text-sm">
                            The same {report.brief.paired} pairs were compared again using the original grading prompt and shorter feedback lists.
                            Original results were reused.
                        </p>
                        {list([
                            ['Spearman’s ρ', report.brief.brief.rho?.toFixed(3) ?? 'Undefined'],
                            [
                                'Median grading time',
                                report.brief.brief.median_ms === null ? '—' : (report.brief.brief.median_ms / 1000).toFixed(1) + ' s',
                            ],
                        ])}
                        <div className="mt-4 flex flex-wrap gap-3">
                            <a className={primary} target="_blank" rel="noopener noreferrer" href={route('admin.brief', { format: 'html' })}>
                                View follow-up
                            </a>
                            {['csv', 'json'].map((format) => (
                                <a key={format} className={secondary} href={route('admin.brief', { format })}>
                                    <Download size={16} />
                                    Download {format.toUpperCase()}
                                </a>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
