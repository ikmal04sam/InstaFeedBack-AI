import { useForm } from '@inertiajs/react';
import { LoaderCircle, Send } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { field, panel, primary, secondary, type EssayResult } from './essay-types';

export function EssayEditor({ original, initial, onCancel }: { original?: EssayResult; initial?: string; onCancel?: () => void }) {
    const { data, setData, errors, processing, post, transform } = useForm({
        title: original?.title ?? '',
        content: initial ?? '',
        task: original?.task ?? '',
        revision_of: original?.id ?? null,
        token: '',
    });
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
        const id = window.crypto.randomUUID?.() ?? '';
        setToken(id);
        setElapsed(0);
        setAssessing(false);
        transform((values) => ({ ...values, token: id || null }));
        post(route('essays.store'), { preserveScroll: 'errors', preserveState: 'errors' });
    }
    const words = data.content.match(/[\p{L}\p{N}]+(?:['’][\p{L}\p{N}]+)?/gu)?.length ?? 0;
    return (
        <form className={panel + ' space-y-5'} onSubmit={submit}>
            <fieldset disabled={processing} className="min-w-0 space-y-5">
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
                        <span className="text-muted-foreground">
                            {words} {words === 1 ? 'word' : 'words'} · {data.content.length.toLocaleString()} / 15,000 characters
                        </span>
                    </div>
                    <textarea
                        required
                        minLength={30}
                        maxLength={15000}
                        id="content"
                        className={field + ' mt-2 min-h-72 text-base! leading-7'}
                        value={data.content}
                        onChange={(e) => setData('content', e.target.value)}
                        placeholder="Write or paste at least 30 characters here…"
                    />
                </div>
                {Object.values(errors).map((error) => (
                    <p key={error} role="alert" className="text-sm text-red-600 dark:text-red-300">
                        {error}
                    </p>
                ))}
                <div className="flex flex-wrap gap-3">
                    <button className={primary} type="submit">
                        {processing ? <LoaderCircle className="size-4 animate-spin" /> : <Send size={16} />}
                        {processing ? 'Reviewing…' : errors.content ? 'Try again' : original ? 'Review revision' : 'Analyse essay'}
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
                        {assessing ? 'Grammar checked. Assessing your writing and preparing feedback…' : 'Checking grammar and reviewing your essay…'}
                    </strong>
                    <p className="mt-1">Keep this page open. Reviews can take several minutes. ({elapsed}s)</p>
                </div>
            )}
        </form>
    );
}
