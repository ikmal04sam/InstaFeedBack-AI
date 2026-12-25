import { panel, primary, secondary } from '@/components/essay-types';
import AppLayout from '@/layouts/app-layout';
import { Head, router } from '@inertiajs/react';
type Results = {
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
            <Head title="UAT results" />
            <div className="mx-auto w-full max-w-5xl space-y-5 p-4 sm:p-6">
                <header className="writing-backdrop flex flex-wrap items-center justify-between gap-4 rounded-2xl p-6 text-white sm:p-8">
                    <div>
                        <h1 className="text-3xl font-semibold">UAT results</h1>
                        <p className="mt-2">
                            {r.count} current {r.count === 1 ? 'response' : 'responses'} · All dates
                        </p>
                    </div>
                    <a className={primary} href={route('admin.uat.export')}>
                        Export summary CSV
                    </a>
                </header>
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
                        <p>Students can sign in and choose UAT questionnaire in the sidebar. Each account contributes one current response.</p>
                    </section>
                ) : (
                    <>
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
                            <h2 className="text-xl font-semibold">Student ratings</h2>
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
