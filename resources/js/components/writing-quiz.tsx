import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { field, panel, primary, secondary } from './essay-types';

export type Quiz = {
    id: string;
    topic: string;
    personalised: boolean;
    prompt: string;
    choices: string[];
    goal: number;
    completed: number;
    correct: number;
    total: number;
    lifetime_correct: number;
    feedback: { id: number; correct: boolean; prompt: string; choice: string; answer: string; why: string } | null;
};

export function WritingQuiz({ quiz }: { quiz: Quiz }) {
    const attempt = useForm({ choice: '', id: quiz.id });
    const goal = useForm({ goal: String(quiz.goal) });
    const [show, setShow] = useState(false);
    const last = quiz.feedback;
    return (
        <section className={panel + ' grid items-start gap-6 lg:grid-cols-[1fr_16rem]'} id="practice">
            <div className="space-y-4">
                <h2 className="text-xl font-semibold">Grammar practice</h2>
                {show && last ? (
                    <div className="space-y-4" role="status">
                        <p className="font-semibold">{last.prompt}</p>
                        <div className="bg-muted space-y-2 rounded-xl p-4 text-sm leading-6">
                            <strong>{last.correct ? 'Correct.' : 'Review this answer.'}</strong>
                            <p>
                                You chose “{last.choice}”. {!last.correct && <>The answer is “{last.answer}”.</>}
                            </p>
                            <p>{last.why}</p>
                        </div>
                        <button className={primary} onClick={() => setShow(false)}>
                            Next question
                        </button>
                    </div>
                ) : (
                    <form
                        className="space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            if (attempt.processing || !attempt.data.choice) return;
                            attempt.transform((data) => ({ ...data, id: quiz.id }));
                            attempt.post(route('practice.answer'), {
                                preserveScroll: true,
                                onSuccess: () => {
                                    attempt.reset();
                                    setShow(true);
                                },
                            });
                        }}
                    >
                        <p className="text-muted-foreground text-sm">
                            {quiz.personalised ? 'From your recurring issues' : 'General practice'} · {quiz.topic}
                        </p>
                        <fieldset className="space-y-2" disabled={attempt.processing}>
                            <legend className="mb-3 font-semibold">{quiz.prompt}</legend>
                            {quiz.choices.map((choice) => (
                                <label
                                    key={choice}
                                    className="hover:bg-muted flex cursor-pointer items-start gap-3 rounded-xl border p-3 text-sm has-checked:border-blue-500"
                                >
                                    <input
                                        type="radio"
                                        required
                                        name="answer"
                                        checked={attempt.data.choice === choice}
                                        onChange={() => attempt.setData('choice', choice)}
                                        className="mt-1 accent-blue-600"
                                    />
                                    {choice}
                                </label>
                            ))}
                        </fieldset>
                        {attempt.errors.choice && <p role="alert">{attempt.errors.choice}</p>}
                        <button type="submit" className={primary} disabled={!attempt.data.choice || attempt.processing}>
                            Check answer
                        </button>
                        {last && (
                            <details className="text-sm">
                                <summary className="cursor-pointer">Previous answer</summary>
                                <p className="mt-2">{last.prompt}</p>
                                <p className="mt-2 font-medium">{last.answer}</p>
                                <p>{last.why}</p>
                            </details>
                        )}
                    </form>
                )}
            </div>
            <aside className="bg-muted/70 space-y-3 rounded-xl p-5 text-sm">
                <h3 className="font-semibold">Weekly goal</h3>
                <p className="text-2xl font-semibold">
                    {quiz.completed} / {quiz.goal}
                </p>
                <progress
                    className="w-full accent-blue-600"
                    aria-label="Weekly questions completed"
                    max={quiz.goal}
                    value={Math.min(quiz.completed, quiz.goal)}
                />
                <p>
                    {quiz.completed >= quiz.goal ? 'Goal reached! ' : ''}
                    {quiz.correct} correct this week.
                </p>
                <p className="text-muted-foreground">Weeks start on Monday in Malaysia.</p>
                <form
                    className="space-y-2"
                    onSubmit={(e) => {
                        e.preventDefault();
                        goal.patch(route('practice.goal'), { preserveScroll: true });
                    }}
                >
                    <label className="block">
                        Questions per week
                        <input
                            className={field + ' mt-2'}
                            type="number"
                            required
                            min={1}
                            max={50}
                            value={goal.data.goal}
                            onChange={(e) => goal.setData('goal', e.target.value)}
                        />
                    </label>
                    <button className={secondary} disabled={goal.processing || Number(goal.data.goal) === quiz.goal}>
                        Save goal
                    </button>
                    <p role="status">{goal.errors.goal ?? (goal.recentlySuccessful ? 'Goal saved.' : '')}</p>
                </form>
                {quiz.total > 0 && (
                    <p className="border-t pt-3">
                        All time · {quiz.lifetime_correct} of {quiz.total} correct ({Math.round((100 * quiz.lifetime_correct) / quiz.total)}%)
                    </p>
                )}
            </aside>
        </section>
    );
}
