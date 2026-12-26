import { panel, primary, secondary } from '@/components/essay-types';
import AppLayout from '@/layouts/app-layout';
import { Head, Link, router } from '@inertiajs/react';
type Results = {
    earlier: boolean;
    sus: { count: number; mean: number | null; median: number | null; scores: number[]; distribution: Record<string, number> } | null;
    count: number;
    devices: Record<string, number>;
    tasks: {
        label: string;
        attempted: number;
        unaided: number;
        assisted: number;
        unsuccessful: number;
        skipped: number;
        percent: number | null;
        active: number | null;
        wait: number | null;
    }[];
    ratings: { label: string; median: number | null; n: number; distribution: number[]; no_opinion: number; blank: number }[];
    comments: { label: string; answers: string[] }[];
};
export default function ResultsPage({ report: r }: { report: Results }) {
    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Administration', href: route('admin.index') },
                { title: 'UAT results', href: route('admin.uat') },
            ]}
        >
            <Head title="UAT and SUS results" />
            <div className="mx-auto w-full max-w-5xl space-y-5 p-4 sm:p-6">
                <header className="writing-backdrop flex flex-wrap items-center justify-between gap-4 rounded-2xl p-6 text-white sm:p-8">
                    <div>
                        <h1 className="text-3xl font-semibold">{r.earlier ? 'Earlier UAT results' : 'UAT and SUS results'}</h1>
                        <p className="mt-2">
                            {r.count} current {r.count === 1 ? 'response' : 'responses'} · All dates
                        </p>
                    </div>
                    <a className={primary} href={route('admin.uat.export', r.earlier ? { earlier: 1 } : {})}>
                        Export summary CSV
                    </a>
                </header>
                <nav aria-label="Survey version" className="flex flex-wrap gap-2">
                    <Link href={route('admin.uat')} className={r.earlier ? secondary : primary} aria-current={!r.earlier ? 'page' : undefined}>
                        UAT + SUS
                    </Link>
                    <Link
                        href={route('admin.uat', { earlier: 1 })}
                        className={r.earlier ? primary : secondary}
                        aria-current={r.earlier ? 'page' : undefined}
                    >
                        Earlier UAT only
                    </Link>
                </nav>
                <p className="text-muted-foreground text-sm">
                    {r.earlier
                        ? 'These responses predate the SUS questions. No SUS score is available.'
                        : 'Only the combined questionnaire is counted here. Earlier responses are reported separately.'}
                </p>
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p>
                        {Object.entries(r.devices)
                            .map(([device, count]) => device + ' ' + count)
                            .join(' · ')}
                    </p>
                    <button className={secondary} onClick={() => router.reload()}>
                        Refresh
                    </button>
                </div>
                {!r.count ? (
                    <section className={panel}>
                        <h2 className="text-xl font-semibold">No submissions yet</h2>
                        {!r.earlier && <p>Students can sign in and choose UAT &amp; SUS survey. Each account contributes one current response.</p>}
                    </section>
                ) : (
                    <>
                        {r.sus && (
                            <section className={panel}>
                                <h2 className="text-xl font-semibold">System Usability Scale</h2>
                                <p className="text-muted-foreground my-2 text-sm">
                                    Scores range from 0 to 100. Higher scores indicate greater perceived usability. This scale does not measure
                                    grading accuracy.
                                </p>
                                <dl className="my-5 grid gap-2 sm:grid-cols-3">
                                    {(
                                        [
                                            ['Mean SUS score', r.sus.mean],
                                            ['Median SUS score', r.sus.median],
                                            ['Complete responses', r.sus.count],
                                        ] as const
                                    ).map(([name, value]) => (
                                        <div key={name} className="bg-muted rounded-xl p-4">
                                            <dt className="text-sm">{name}</dt>
                                            <dd className="mt-1 text-2xl font-semibold tabular-nums">{value ?? '—'}</dd>
                                        </div>
                                    ))}
                                </dl>
                                <h3 className="mb-2 font-semibold">Score distribution</h3>
                                {Object.entries(r.sus.distribution).map(([range, count]) => (
                                    <div key={range} className="grid grid-cols-[6rem_1fr_2rem] items-center gap-2 py-1 text-sm tabular-nums">
                                        <span>{range}</span>
                                        <progress
                                            className="h-3 w-full min-w-0 accent-blue-600"
                                            aria-label={'Responses scoring ' + range}
                                            value={count}
                                            max={r.count}
                                        />
                                        <strong className="text-right">{count}</strong>
                                    </div>
                                ))}
                                <details className="mt-4 border-t pt-3">
                                    <summary className="cursor-pointer font-medium">Individual SUS scores, lowest first</summary>
                                    <ul className="my-3 flex flex-wrap gap-2">
                                        {r.sus.scores.map((value, i) => (
                                            <li key={i} className="bg-muted rounded-lg px-3 py-1 tabular-nums">
                                                {value}
                                            </li>
                                        ))}
                                    </ul>
                                    <p className="text-muted-foreground text-sm">
                                        Scores are shown without names or account IDs. Keep small groups private.
                                    </p>
                                </details>
                            </section>
                        )}
                        <section className={panel}>
                            <h2 className="text-xl font-semibold">Task completion</h2>
                            <p className="my-3 text-sm">Unaided completion excludes skipped tasks. Median times use reported values only.</p>
                            {r.tasks.map((t, i) => (
                                <article key={i} className="space-y-2 border-t py-4">
                                    <h3 className="font-medium">
                                        T{i + 1} · {t.label}
                                    </h3>
                                    <p className="text-sm">
                                        {t.unaided} of {t.attempted} unaided {t.percent === null ? '' : '(' + t.percent + '%)'} · {t.assisted}{' '}
                                        assisted · {t.unsuccessful} unsuccessful · {t.skipped} skipped
                                    </p>
                                    {t.percent !== null && (
                                        <progress
                                            aria-label={'Unaided completion for task ' + (i + 1)}
                                            value={t.percent}
                                            max={100}
                                            className="h-3 w-full accent-blue-600"
                                        />
                                    )}
                                    <p className="text-muted-foreground text-sm">
                                        Median active time {t.active === null ? 'unavailable' : t.active + ' s'} · Median wait{' '}
                                        {t.wait === null ? 'unavailable' : t.wait + ' s'}
                                    </p>
                                </article>
                            ))}
                        </section>
                        <section className={panel}>
                            <h2 className="text-xl font-semibold">{r.earlier ? 'Student ratings' : 'Writing experience and AI feedback'}</h2>
                            <p className="my-3 text-sm">1 means strongly disagree and 5 means strongly agree.</p>
                            {r.ratings.map((q, i) => (
                                <article key={i} className="space-y-2 border-t py-4">
                                    <h3 className="font-medium">
                                        Q{i + 1} · {q.label}
                                    </h3>
                                    <p className="text-sm">
                                        Median {q.median ?? 'unavailable'} · {q.n} rated · {q.no_opinion} no opinion · {q.blank} blank
                                    </p>
                                    <div className="grid grid-cols-5 gap-2">
                                        {q.distribution.map((count, j) => (
                                            <div className="bg-muted rounded-lg p-2 text-center text-sm" key={j}>
                                                <span className="block text-xs">★ {j + 1}</span>
                                                <strong>{count}</strong>
                                            </div>
                                        ))}
                                    </div>
                                </article>
                            ))}
                        </section>
                        <section className={panel}>
                            <h2 className="text-xl font-semibold">Optional comments</h2>
                            <p className="my-3 text-sm">
                                Shown in random order per question. Keep these comments private. Check for identifying details before quoting them.
                            </p>
                            {r.comments.map((c) => (
                                <details key={c.label} className="border-t py-4">
                                    <summary className="cursor-pointer font-medium">
                                        {c.label} ({c.answers.length})
                                    </summary>
                                    {c.answers.map((a, i) => (
                                        <p className="bg-muted mt-3 rounded-lg p-4 [overflow-wrap:anywhere] whitespace-pre-wrap" key={i}>
                                            {a}
                                        </p>
                                    ))}
                                </details>
                            ))}
                        </section>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
