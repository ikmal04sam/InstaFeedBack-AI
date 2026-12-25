import { router, useForm } from '@inertiajs/react';
import { BookOpen, LoaderCircle, Send } from 'lucide-react';
import { useEffect, useRef } from 'react';
import { field, primary, type EssayResult, type Guidance } from './essay-types';

export function GuidanceList({ items }: { items?: Guidance[] }) {
    if (!items?.length) return null;
    return (
        <details className="rounded-xl border p-3 text-sm">
            <summary className="cursor-pointer font-medium">Retrieved guidance ({items.length})</summary>
            <p className="text-muted-foreground mt-3">
                The model received these passages as context. Individual comments may draw on other information.
            </p>
            {items.map((item, i) => (
                <div className="mt-3 border-t pt-3" key={i}>
                    <div className="flex items-center gap-2 font-medium">
                        <BookOpen className="size-4 shrink-0" />
                        {item.source}
                        {item.chunk !== null ? ' · Passage ' + (item.chunk + 1) : ''}
                    </div>
                    <p className="text-muted-foreground mt-1 leading-6">{item.excerpt}</p>
                </div>
            ))}
        </details>
    );
}

export function EssayTutor({ essay }: { essay: EssayResult }) {
    const { data, setData, post, processing, errors, reset } = useForm({ question: '' });
    const turns = essay.conversation;
    const latestId = turns.at(-1)?.id;
    const log = useRef<HTMLDivElement>(null);
    useEffect(() => {
        if (log.current) log.current.scrollTop = log.current.scrollHeight;
    }, [latestId, processing]);
    return (
        <div className="space-y-4 print:hidden">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h3 className="text-lg font-semibold">Ask about this draft</h3>
                {turns.length > 0 && (
                    <button
                        type="button"
                        disabled={processing}
                        className="text-sm underline"
                        onClick={() => {
                            if (confirm('Delete the entire tutor conversation for this draft?'))
                                router.delete(route('tutor.clear', essay.id), { preserveScroll: true });
                        }}
                    >
                        Clear chat
                    </button>
                )}
            </div>
            <p className="text-muted-foreground text-sm">
                Questions and replies stay with this draft. The tutor can explain the review and suggest changes. Your marks stay the same.
            </p>
            {!turns.length && (
                <div className="flex flex-wrap gap-2">
                    {['How could I improve my organisation?', 'Explain a grammar issue in my draft.', 'Which point needs more evidence?'].map(
                        (prompt) => (
                            <button
                                type="button"
                                className="hover:bg-muted rounded-xl border px-3 py-2 text-left text-sm"
                                disabled={processing}
                                key={prompt}
                                onClick={() => setData('question', prompt)}
                            >
                                {prompt}
                            </button>
                        ),
                    )}
                </div>
            )}
            <div className="max-h-[28rem] space-y-4 overflow-y-auto text-sm leading-6" ref={log} role="log" aria-label="Tutor conversation">
                {turns.length === 20 && <p className="text-muted-foreground text-xs">Showing the latest 20 exchanges.</p>}
                {turns.map((turn) => (
                    <div key={turn.id} className="space-y-3">
                        <p className="ml-auto w-fit max-w-[90%] rounded-2xl rounded-br-sm bg-blue-600 p-3 whitespace-pre-wrap text-white">
                            {turn.question}
                        </p>
                        <div className="bg-muted/60 space-y-2 rounded-2xl rounded-bl-sm p-4">
                            <strong>AI tutor</strong>
                            <p className="whitespace-pre-wrap">{turn.answer}</p>
                            <GuidanceList items={turn.sources} />
                        </div>
                    </div>
                ))}
                {processing && (
                    <p className="flex items-center gap-2">
                        <LoaderCircle className="size-4 animate-spin" />
                        Reading your draft. This may take a few minutes.
                    </p>
                )}
            </div>
            <form
                className="space-y-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!processing && data.question.trim()) post(route('tutor.ask', essay.id), { preserveScroll: true, onSuccess: () => reset() });
                }}
            >
                <label className="block text-sm font-medium">
                    Your question
                    <textarea
                        className={field + ' mt-2 min-h-24'}
                        placeholder="What would you like to understand?"
                        maxLength={600}
                        required
                        value={data.question}
                        disabled={processing}
                        onChange={(e) => setData('question', e.target.value)}
                    />
                </label>
                {errors.question && (
                    <p role="alert" className="text-sm text-red-600">
                        {errors.question}
                    </p>
                )}
                <div className="flex items-center justify-between gap-2">
                    <span className="text-muted-foreground text-xs">{data.question.length} / 600</span>
                    <button className={primary} disabled={processing || !data.question.trim()}>
                        <Send size={15} />
                        Ask tutor
                    </button>
                </div>
            </form>
        </div>
    );
}
