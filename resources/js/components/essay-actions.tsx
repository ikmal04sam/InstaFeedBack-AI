import { type SharedData } from '@/types';
import { router, useForm, usePage } from '@inertiajs/react';
import { diffWordsWithSpace } from 'diff';
import { useMemo, useState } from 'react';
import { field, panel, secondary, type EssayResult, type Previous } from './essay-types';

export function ManageEssay({ essay }: { essay: EssayResult }) {
    const user = usePage<SharedData>().props.auth.user.id;
    const [renaming, rename] = useState(false);
    const { data, setData, errors, processing, patch } = useForm({ title: essay.title });
    return (
        <div className="flex flex-wrap items-center gap-4 text-sm print:hidden">
            {renaming ? (
                <form
                    className="flex flex-wrap items-center gap-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        patch(route('essays.update', essay.id), { preserveScroll: true, onSuccess: () => rename(false) });
                    }}
                >
                    <input
                        className={field}
                        required
                        maxLength={120}
                        aria-label="Essay title"
                        value={data.title}
                        onChange={(e) => setData('title', e.target.value)}
                    />
                    <button disabled={processing} className={secondary}>
                        Save title
                    </button>
                    <button type="button" onClick={() => rename(false)}>
                        Cancel
                    </button>
                    {errors.title && <span role="alert">{errors.title}</span>}
                </form>
            ) : (
                <button className="underline" onClick={() => rename(true)}>
                    Rename
                </button>
            )}
            <button
                className="text-red-700 underline dark:text-red-300"
                onClick={() => {
                    if (
                        confirm(
                            'Permanently delete “' +
                                essay.title +
                                '” and its feedback? Later drafts will remain, but their link to this essay will be removed.',
                        )
                    ) {
                        router.delete(route('essays.destroy', essay.id), {
                            onSuccess: () => {
                                try {
                                    sessionStorage.removeItem('essay:' + user + ':' + essay.id);
                                } catch {
                                    /* No session storage. */
                                }
                            },
                        });
                    }
                }}
            >
                Delete review
            </button>
        </div>
    );
}

export function RateReview({ essay }: { essay: EssayResult }) {
    const { data, setData, patch, processing, errors, recentlySuccessful } = useForm({
        rating: essay.rating ?? 0,
        rating_note: essay.rating_note ?? '',
    });
    return (
        <form
            className={panel + ' space-y-4 print:hidden'}
            onSubmit={(e) => {
                e.preventDefault();
                patch(route('essays.update', essay.id), { preserveScroll: true });
            }}
        >
            <fieldset>
                <legend className="font-semibold">How useful was this feedback?</legend>
                <div className="mt-3 flex flex-wrap gap-2">
                    {[1, 2, 3, 4, 5].map((score) => (
                        <label key={score} className="cursor-pointer">
                            <input
                                type="radio"
                                className="peer sr-only"
                                name="rating"
                                checked={data.rating === score}
                                onChange={() => setData('rating', score)}
                            />
                            <span className="flex size-10 items-center justify-center rounded-full border peer-checked:bg-blue-600 peer-checked:text-white peer-focus-visible:outline-2">
                                {score}
                            </span>
                        </label>
                    ))}
                </div>
                <p className="text-muted-foreground mt-2 text-sm">1 means not useful. 5 means very useful.</p>
            </fieldset>
            <label className="block text-sm">
                What was helpful or inaccurate? (optional)
                <textarea
                    className={field + ' mt-2'}
                    maxLength={500}
                    value={data.rating_note}
                    onChange={(e) => setData('rating_note', e.target.value)}
                />
            </label>
            <button className={secondary} disabled={!data.rating || processing}>
                {essay.rating ? 'Update rating' : 'Save rating'}
            </button>
            <span role="status" className="ml-3 text-sm">
                {recentlySuccessful ? 'Rating saved.' : (errors.rating ?? errors.rating_note)}
            </span>
        </form>
    );
}

export function CompareDrafts({ previous, essay }: { previous: Previous; essay: EssayResult }) {
    const changes = useMemo(() => diffWordsWithSpace(previous.content, essay.content, { maxEditLength: 1200 }), [previous.content, essay.content]);
    return (
        <details className="mt-4 rounded-xl border p-4 print:hidden">
            <summary className="cursor-pointer font-semibold">Compare both drafts</summary>
            {previous.same_rubric && (
                <div className="mt-3 flex flex-wrap gap-4 text-sm">
                    {Object.entries(essay.analysis.rubric?.components ?? {}).map(
                        ([key, c]) =>
                            previous.components[key] && (
                                <span key={key}>
                                    {c.name} {previous.components[key].score} → {c.score} / 20
                                </span>
                            ),
                    )}
                </div>
            )}
            <p className="text-muted-foreground my-3 text-sm">
                {changes
                    ? 'Removed words are crossed out. Added words are underlined.'
                    : 'These drafts differ too much for word highlighting. Both texts are shown below.'}
            </p>
            <div className="grid gap-4 md:grid-cols-2">
                {[false, true].map((current) => (
                    <section key={String(current)} className="bg-muted/40 min-w-0 rounded-lg p-4">
                        <h3 className="mb-3 font-semibold">
                            {current ? 'Current' : 'Previous'} · {current ? essay.word_count : previous.word_count} words
                        </h3>
                        <p className="leading-7 whitespace-pre-wrap">
                            {changes
                                ? changes.map((part, i) =>
                                      part.added ? (
                                          current ? (
                                              <ins className="bg-emerald-100 text-emerald-950" key={i}>
                                                  {part.value}
                                              </ins>
                                          ) : null
                                      ) : part.removed ? (
                                          !current ? (
                                              <del className="bg-rose-100 text-rose-950" key={i}>
                                                  {part.value}
                                              </del>
                                          ) : null
                                      ) : (
                                          part.value
                                      ),
                                  )
                                : current
                                  ? essay.content
                                  : previous.content}
                        </p>
                    </section>
                ))}
            </div>
        </details>
    );
}
