import { field, panel, primary, secondary } from '@/components/essay-types';
import AppLayout from '@/layouts/app-layout';
import { Head, router, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import sampleDraft from '../../../docs/phase-20/reading-draft.txt?raw';
type Task = { outcome: string; active: string; wait: string };
type Answers = { tasks: Task[]; device: string; ratings: string[]; comments: string[] };
type Questions = { tasks: string[]; ratings: string[]; comments: string[] };
export default function Uat({ questions, existing }: { questions: Questions; existing: Answers | null }) {
    const empty = () => ({ outcome: '', active: '', wait: '' });
    const { data, setData, post, processing, errors, isDirty } = useForm({
        device: existing?.device ?? '',
        consent: false as boolean,
        tasks: questions.tasks.map((_, i) => {
            const t = existing?.tasks[i];
            return t ? { outcome: t.outcome, active: t.active ?? '', wait: t.wait ?? '' } : empty();
        }),
        ratings: questions.ratings.map((_, i) => existing?.ratings[i] ?? ''),
        comments: questions.comments.map((_, i) => existing?.comments[i] ?? ''),
    });
    const [editing, edit] = useState(!existing);
    const [busy, setBusy] = useState(false);
    const observed = data.tasks.filter((t) => t.outcome).length;
    useEffect(() => {
        if (!editing || !isDirty || processing) return;
        const warn = (event: BeforeUnloadEvent) => {
            event.preventDefault();
            event.returnValue = true;
        };
        window.addEventListener('beforeunload', warn);
        const unsubscribe = router.on('before', ({ detail: { visit } }) => {
            if (visit.method === 'get' && !visit.prefetch && !window.confirm('Leave the questionnaire and lose your unsaved changes?')) return false;
        });
        return () => {
            window.removeEventListener('beforeunload', warn);
            unsubscribe();
        };
    }, [editing, isDirty, processing]);
    const task = (i: number, values: Partial<Task>) =>
        setData(
            'tasks',
            data.tasks.map((t, j) => (j === i ? { ...t, ...values } : t)),
        );
    return (
        <AppLayout breadcrumbs={[{ title: 'UAT questionnaire', href: route('uat.index') }]}>
            <Head title="UAT questionnaire" />
            <div className="mx-auto w-full max-w-4xl space-y-5 p-4 sm:p-6">
                <header className="writing-backdrop rounded-2xl p-4 text-white sm:p-8">
                    <h1 className="text-2xl font-semibold tracking-tight sm:text-3xl">Student acceptance questionnaire</h1>
                    <p className="mt-2 text-sm">
                        Share your experience of the writing review. Participation is voluntary and has no effect on your marks.
                    </p>
                </header>
                {!editing ? (
                    <section className={panel}>
                        <h2 className="text-xl font-semibold" role="status">
                            Your response is saved
                        </h2>
                        <p className="my-3">Only your latest submission counts. You can change it or remove it from future reports.</p>
                        <div className="flex flex-wrap gap-3">
                            <button disabled={busy} className={primary} onClick={() => edit(true)}>
                                Edit response
                            </button>
                            <button
                                disabled={busy}
                                className={secondary}
                                onClick={() => {
                                    if (
                                        window.confirm(
                                            'Permanently remove your response and comments? Previously exported statistics will remain unchanged.',
                                        )
                                    ) {
                                        setBusy(true);
                                        router.delete(route('uat.withdraw'), { preserveState: false, onFinish: () => setBusy(false) });
                                    }
                                }}
                            >
                                Withdraw response
                            </button>
                        </div>
                    </section>
                ) : (
                    <form
                        className="space-y-5"
                        onSubmit={(e) => {
                            e.preventDefault();
                            post(route('uat.save'), { preserveState: 'errors', onError: () => document.getElementById('uat-errors')?.focus() });
                        }}
                    >
                        <nav aria-label="Questionnaire sections" className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {['Tasks', 'Ratings', 'Comments', 'Review'].map((label) => (
                                <a key={label} className={secondary} href={'#uat-' + label.toLowerCase()}>
                                    {label}
                                </a>
                            ))}
                        </nav>
                        <section className={panel} id="uat-tasks" tabIndex={-1}>
                            <h2 className="text-xl font-semibold">1. Record the session</h2>
                            <p className="my-3 text-sm leading-6">
                                Use this form after trying the tasks, or keep it open in a separate tab. Changes are saved only when you submit.
                                Choose Skipped for anything you did not try. Enter times in whole seconds only if measured.
                            </p>
                            <div className="bg-muted my-4 rounded-xl p-4 text-sm">
                                <p>
                                    <strong>Sample question</strong>
                                </p>
                                <p className="mt-1">Should schools set aside time for independent reading? Give reasons.</p>
                                <div className="mt-3 flex flex-wrap items-center gap-3">
                                    <a
                                        download="reading-draft.txt"
                                        className={secondary}
                                        href={'data:text/plain;charset=utf-8,' + encodeURIComponent(sampleDraft)}
                                    >
                                        Download sample draft
                                    </a>
                                    <a
                                        className="underline"
                                        href={route('dashboard', { section: 'essay-review' })}
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    >
                                        Open editor in a new tab
                                    </a>
                                </div>
                            </div>
                            <label className="block max-w-sm text-sm font-medium">
                                Device used
                                <select className={field + ' mt-1'} required value={data.device} onChange={(e) => setData('device', e.target.value)}>
                                    <option value="">Choose a device</option>
                                    {['Phone', 'Tablet', 'Laptop', 'Desktop'].map((v) => (
                                        <option key={v}>{v}</option>
                                    ))}
                                </select>
                            </label>
                            <div className="my-5 flex items-center gap-3">
                                <progress
                                    className="min-w-0 flex-1 accent-blue-600"
                                    value={observed}
                                    max={questions.tasks.length}
                                    aria-label="Tasks recorded"
                                />
                                <span className="text-sm" role="status">
                                    {observed} of {questions.tasks.length} recorded
                                </span>
                            </div>
                            {questions.tasks.map((label, i) => {
                                const row = data.tasks[i];
                                return (
                                    <fieldset key={label} className="mt-5 min-w-0 rounded-xl border p-4">
                                        <legend className="px-1 font-medium">
                                            T{i + 1} · {label}
                                        </legend>
                                        <div className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                                            <label className="col-span-2">
                                                Outcome
                                                <select
                                                    className={field + ' mt-1'}
                                                    required
                                                    value={row.outcome}
                                                    onChange={(e) =>
                                                        task(
                                                            i,
                                                            e.target.value === 'Skipped'
                                                                ? { ...empty(), outcome: 'Skipped' }
                                                                : { outcome: e.target.value },
                                                        )
                                                    }
                                                >
                                                    <option value="">Choose an outcome</option>
                                                    <option value="Unaided">Completed unaided</option>
                                                    <option value="Assisted">Completed with help</option>
                                                    <option>Unsuccessful</option>
                                                    <option>Skipped</option>
                                                </select>
                                            </label>
                                            {(['active', 'wait'] as const).map((k) => (
                                                <label key={k}>
                                                    {k === 'active' ? 'Active' : 'Waiting'} (s)
                                                    <input
                                                        className={field + ' mt-1 disabled:opacity-50'}
                                                        type="number"
                                                        inputMode="numeric"
                                                        min="0"
                                                        max="86400"
                                                        disabled={row.outcome === 'Skipped'}
                                                        value={row[k]}
                                                        onChange={(e) => task(i, { [k]: e.target.value })}
                                                    />
                                                </label>
                                            ))}
                                        </div>
                                    </fieldset>
                                );
                            })}
                        </section>
                        <section className={panel} id="uat-ratings" tabIndex={-1}>
                            <h2 className="text-xl font-semibold">2. Rate your experience</h2>
                            <p className="my-3 text-sm">
                                All ratings are optional. Leave a question unanswered or choose No opinion if you are unsure.
                            </p>
                            {questions.ratings.map((label, i) => (
                                <label key={label} className="flex flex-col gap-3 border-t py-4 sm:flex-row sm:items-center sm:justify-between">
                                    <span>
                                        Q{i + 1} · {label}
                                    </span>
                                    <select
                                        value={data.ratings[i]}
                                        className={field + ' sm:max-w-56'}
                                        onChange={(e) =>
                                            setData(
                                                'ratings',
                                                data.ratings.map((v, j) => (j === i ? e.target.value : v)),
                                            )
                                        }
                                    >
                                        <option value="">Unanswered</option>
                                        {['Strongly disagree', 'Disagree', 'Neutral', 'Agree', 'Strongly agree'].map((v, n) => (
                                            <option value={String(n + 1)} key={v}>
                                                {n + 1} · {v}
                                            </option>
                                        ))}
                                        <option value="NA">No opinion</option>
                                    </select>
                                </label>
                            ))}
                        </section>
                        <section className={panel} id="uat-comments" tabIndex={-1}>
                            <h2 className="text-xl font-semibold">3. Add comments (optional)</h2>
                            <p className="mt-2 text-sm">Administrators can read your words. Leave out names, contact details and essay text.</p>
                            {questions.comments.map((label, i) => (
                                <label className="mt-5 block font-medium" key={label}>
                                    {label}
                                    <textarea
                                        maxLength={800}
                                        rows={3}
                                        className={field + ' mt-2 font-normal'}
                                        value={data.comments[i]}
                                        onChange={(e) =>
                                            setData(
                                                'comments',
                                                data.comments.map((v, j) => (j === i ? e.target.value : v)),
                                            )
                                        }
                                    />
                                </label>
                            ))}
                        </section>
                        <section className={panel} id="uat-review" tabIndex={-1}>
                            <h2 className="mb-3 text-xl font-semibold">4. Review and submit</h2>
                            <p className="mb-3 text-sm font-medium">
                                {observed} of {questions.tasks.length} tasks recorded · {data.ratings.filter(Boolean).length} of{' '}
                                {questions.ratings.length} ratings selected
                            </p>
                            <p className="text-sm leading-6">
                                Your encrypted response is linked to this account so you can edit or withdraw it. Administrators see group statistics
                                and comments without account labels. Summary downloads exclude comments. Previously exported totals cannot be
                                recalled.
                            </p>
                            <label className="my-4 flex items-start gap-3">
                                <input
                                    required
                                    className="mt-1 size-4 shrink-0"
                                    type="checkbox"
                                    checked={data.consent}
                                    onChange={(e) => setData('consent', e.target.checked)}
                                />
                                I agree to share these responses for the InstaFeedback AI project evaluation.
                            </label>
                            <div id="uat-errors" role="alert" tabIndex={-1} className="text-red-700 dark:text-red-300">
                                {Object.values(errors).map((err, i) => (
                                    <p key={i}>{err}</p>
                                ))}
                            </div>
                            <div className="flex flex-wrap gap-3">
                                <button className={primary + ' max-sm:w-full'} disabled={processing} aria-busy={processing}>
                                    {processing && <LoaderCircle aria-hidden className="size-4 motion-safe:animate-spin" />}
                                    {processing ? 'Saving…' : existing ? 'Update response' : 'Submit response'}
                                </button>
                                {existing && (
                                    <button type="button" className={secondary} disabled={processing} onClick={() => router.get(route('uat.index'))}>
                                        Cancel
                                    </button>
                                )}
                            </div>
                        </section>
                    </form>
                )}
            </div>
        </AppLayout>
    );
}
