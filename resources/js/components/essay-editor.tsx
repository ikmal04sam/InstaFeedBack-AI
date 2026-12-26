import { canSaveDraft, setDraftRecovery } from '@/lib/draft-storage';
import type { SharedData } from '@/types';
import { useForm, usePage } from '@inertiajs/react';
import { LoaderCircle, Send } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { readEssay } from './essay-import';
import { field, panel, primary, secondary, type EssayResult } from './essay-types';

export function EssayEditor({ original, initial, onCancel }: { original?: EssayResult; initial?: string; onCancel?: () => void }) {
    const { auth, requireBackgroundReview } = usePage<SharedData>().props;
    const writer = auth.user.id;
    const key = 'essay:' + writer + ':' + (original?.id ?? 'new');
    const base = {
        title: original?.title ?? '',
        content: initial ?? '',
        task: original?.task ?? '',
        revision_of: original?.id ?? null,
        token: '',
        background: requireBackgroundReview,
    };
    const [recovery, setRecovery] = useState(() => canSaveDraft(writer));
    const [saved, setSaved] = useState('');
    const [importing, setImporting] = useState(false);
    const [message, setMessage] = useState('');
    const [draft] = useState(() => {
        try {
            const raw = recovery && sessionStorage.getItem(key);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (['title', 'task', 'content'].every((k) => typeof parsed[k] === 'string'))
                    return { ...base, title: String(parsed.title), content: String(parsed.content), task: String(parsed.task) };
            }
        } catch {
            /* Private browsing may disable tab storage. */
        }
        return base;
    });
    const { data, setData, errors, processing, post, transform } = useForm(draft);
    useEffect(() => {
        try {
            const { title, content, task } = data;
            if (!recovery || (title === base.title && task === base.task && content === base.content)) {
                sessionStorage.removeItem(key);
                setSaved('');
            } else {
                sessionStorage.setItem(key, JSON.stringify({ title, task, content }));
                setSaved('Draft saved in this tab');
            }
        } catch {
            setSaved('Draft storage unavailable. Keep a separate copy.');
        }
    }, [data, recovery, key, base.title, base.content, base.task]);
    async function importFile(file: File) {
        if (data.content && !window.confirm('Replace the current draft text with this file?')) return;
        setImporting(true);
        try {
            const content = await readEssay(file);
            setData({ ...data, content, title: data.title || file.name.replace(/\.[^.]+$/, '').slice(0, 120) });
            setMessage('Text imported locally. Check the wording and line breaks before submitting.');
        } catch (error) {
            setMessage(
                error instanceof Error && /^(Choose|No readable|This file)/.test(error.message)
                    ? error.message
                    : 'Cannot read this file. Try an unprotected document or paste the text.',
            );
        } finally {
            setImporting(false);
        }
    }
    const [token, setToken] = useState('');
    const [assessing, setAssessing] = useState(false);
    const [elapsed, setElapsed] = useState(0);
    useEffect(() => {
        if (!processing) return;
        const started = Date.now();
        const timer = setInterval(() => setElapsed(Math.floor((Date.now() - started) / 1000)), 1000);
        const abort = new AbortController();
        let poll: number | undefined;
        async function check() {
            try {
                const response = await fetch(route('essays.status', { token }), {
                    signal: abort.signal,
                    headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (response.ok && (await response.json()).grammar_checked) {
                    setAssessing(true);
                    return;
                }
            } catch {
                /* A missed status update should not interrupt submission. */
            }
            if (!abort.signal.aborted) poll = window.setTimeout(check, 3000);
        }
        if (token) poll = window.setTimeout(check, 2000);
        return () => {
            clearInterval(timer);
            clearTimeout(poll);
            abort.abort();
        };
    }, [processing, token]);
    function submit(e: FormEvent) {
        e.preventDefault();
        if (processing) return;
        const id =
            window.crypto.randomUUID?.() ??
            'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, (c) => {
                const n = crypto.getRandomValues(new Uint8Array(1))[0] % 16;
                return (c === 'x' ? n : (n & 3) | 8).toString(16);
            });
        setToken(id);
        setElapsed(0);
        setAssessing(false);
        transform((values) => ({ ...values, token: id || null }));
        post(route('essays.store'), {
            preserveScroll: 'errors',
            preserveState: 'errors',
            onSuccess: () => {
                try {
                    sessionStorage.removeItem(key);
                } catch {
                    /* Storage unavailable. */
                }
            },
        });
    }
    const words = data.content.match(/[\p{L}\p{N}]+(?:['’][\p{L}\p{N}]+)?/gu)?.length ?? 0;
    return (
        <form className={panel + ' space-y-5'} onSubmit={submit} aria-busy={processing || importing}>
            <fieldset disabled={processing || importing} className="min-w-0 space-y-5">
                <div className="grid grid-cols-2 gap-2 md:hidden">
                    <a className={secondary} href="#content">
                        Write essay
                    </a>
                    <a className={secondary} href="#essay-file">
                        Import file
                    </a>
                </div>
                <div className="rounded-xl border p-3 text-sm">
                    <label className="flex cursor-pointer items-center gap-3 font-medium">
                        <input
                            type="checkbox"
                            className="size-4 shrink-0"
                            checked={recovery}
                            aria-describedby="draft-privacy"
                            onChange={(event) => {
                                const enabled = event.target.checked;
                                try {
                                    if (setDraftRecovery(writer, enabled)) setRecovery(enabled);
                                } catch {
                                    setSaved('Storage unavailable. Keep a separate copy.');
                                }
                            }}
                        />
                        Save drafts in this tab
                    </label>
                    <p className="text-muted-foreground mt-1 leading-5" id="draft-privacy">
                        {recovery
                            ? 'You can refresh to restore this draft. Logging out clears your drafts in this tab.'
                            : 'Draft recovery is off. Refreshing or leaving this page can discard your work.'}{' '}
                        Submitted reviews stay in your history until you delete them.
                    </p>
                </div>
                {saved && (
                    <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span>{saved}</span>
                        <button
                            type="button"
                            className="underline"
                            onClick={() => {
                                if (confirm('Discard the saved changes in this tab?')) setData(base);
                            }}
                        >
                            Discard changes
                        </button>
                    </div>
                )}
                <label className="block text-sm font-semibold">
                    Essay title <span className="text-muted-foreground font-normal">(optional)</span>
                    <input
                        maxLength={120}
                        className={field + ' mt-2 font-normal'}
                        value={data.title}
                        onChange={(e) => setData('title', e.target.value)}
                        placeholder="Give this draft a name"
                    />
                </label>
                <label className="block text-sm font-semibold">
                    Assignment question <span className="text-muted-foreground font-normal">(optional)</span>
                    <textarea
                        className={field + ' mt-2 min-h-24 font-normal'}
                        value={data.task}
                        maxLength={3000}
                        onChange={(e) => setData('task', e.target.value)}
                        placeholder="Paste the question and any instructions here."
                    />
                </label>
                <p className="text-muted-foreground text-sm">
                    {data.task.trim()
                        ? 'Full assessment out of 60, including task fulfilment.'
                        : 'Without a question, this draft receives a provisional score out of 40 for language and organisation.'}
                </p>
                <div>
                    <div className="flex flex-wrap justify-between gap-2 text-sm">
                        <label className="font-semibold" htmlFor="content">
                            Your essay
                        </label>
                        <span className="text-muted-foreground" id="draft-count">
                            {words} {words === 1 ? 'word' : 'words'} · {data.content.length.toLocaleString()} / 15,000 characters
                        </span>
                    </div>
                    <textarea
                        required
                        minLength={30}
                        maxLength={15000}
                        id="content"
                        aria-describedby="draft-count draft-limit"
                        aria-invalid={!!errors.content}
                        className={field + ' mt-2 min-h-72 text-base! leading-7'}
                        value={data.content}
                        onChange={(e) => setData('content', e.target.value)}
                        placeholder="Write or paste at least 30 characters here…"
                    />
                    <p id="draft-limit" className="text-muted-foreground mt-2 text-xs">
                        {data.content.trim().length < 30
                            ? 30 - data.content.trim().length + ' more characters needed to submit.'
                            : 'Minimum length reached.'}
                    </p>
                </div>
                <label className="block text-sm">
                    Import text from TXT, DOCX or PDF (5 MB maximum)
                    <input
                        type="file"
                        id="essay-file"
                        accept=".txt,.docx,.pdf"
                        className="file:bg-muted file:text-foreground mt-2 block w-full max-w-full min-w-0 truncate text-sm file:mr-3 file:rounded-full file:px-4 file:py-2"
                        onChange={(e) => {
                            const file = e.target.files?.[0];
                            e.target.value = '';
                            if (file) void importFile(file);
                        }}
                    />
                </label>
                <p role="status" className="text-muted-foreground text-sm">
                    {importing ? 'Reading your file…' : message}
                </p>
                {requireBackgroundReview ? (
                    <p className="text-muted-foreground text-sm">Track your review on the dashboard after submitting.</p>
                ) : (
                    <label className="flex items-start gap-2 text-sm">
                        <input
                            type="checkbox"
                            className="mt-0.5 size-4 shrink-0"
                            checked={data.background}
                            disabled={requireBackgroundReview}
                            onChange={(e) => setData('background', e.target.checked)}
                        />
                        Review in the background and show progress on my dashboard
                    </label>
                )}
                {Object.values(errors).map((error) => (
                    <p key={error} role="alert" className="text-sm text-red-600 dark:text-red-300">
                        {error}
                    </p>
                ))}
                <div className="flex flex-wrap gap-3">
                    <button className={primary + ' max-sm:w-full'} type="submit">
                        {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Send size={16} />}
                        {processing
                            ? data.background
                                ? 'Submitting…'
                                : 'Reviewing…'
                            : errors.content
                              ? 'Try again'
                              : original
                                ? 'Review revision'
                                : 'Analyse essay'}
                    </button>
                    {onCancel && (
                        <button className={secondary} type="button" onClick={onCancel}>
                            Cancel revision
                        </button>
                    )}
                </div>
            </fieldset>
            {processing && (
                <div className="bg-muted rounded-xl p-4 text-sm">
                    <strong role="status">
                        {data.background
                            ? 'Submitting your draft for background review…'
                            : assessing
                              ? 'Grammar checked. Assessing your writing and preparing feedback…'
                              : 'Checking grammar and reviewing your essay…'}
                    </strong>
                    <p className="mt-1">
                        {data.background ? 'Wait for the dashboard to open.' : 'Keep this page open. Reviews can take several minutes.'} ({elapsed}s)
                    </p>
                </div>
            )}
        </form>
    );
}
