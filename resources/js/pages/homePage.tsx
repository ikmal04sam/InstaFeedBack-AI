import { Brand } from '@/components/brand';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, FilePenLine, LayoutDashboard, LogIn } from 'lucide-react';

export default function HomePage() {
    const { auth } = usePage<SharedData>().props;

    return (
        <div className="writing-backdrop min-h-svh text-white">
            <Head title="AI essay feedback" />
            <header className="border-b border-white/10 bg-white/[0.025]">
                <nav className="mx-auto flex max-w-6xl items-center justify-between px-4 py-5 sm:px-8 sm:py-6 sm:text-xl">
                    <Brand />
                    <Link
                        href={auth.user ? route('dashboard') : route('login')}
                        className="inline-flex items-center gap-2 rounded-full border border-white/30 bg-black/15 px-4 py-2 text-sm font-medium transition hover:bg-white/15"
                    >
                        {auth.user ? <LayoutDashboard size={16} /> : <LogIn size={16} />}
                        {auth.user ? 'Dashboard' : 'Log in'}
                    </Link>
                </nav>
            </header>
            <main className="mx-auto max-w-6xl px-5 py-12 text-center sm:px-8 lg:py-[9vh]">
                <h1 className="text-4xl leading-[1.1] font-semibold tracking-tight text-balance sm:text-6xl lg:text-[5rem]">
                    What’s next for <br />
                    <span className="bg-linear-to-r from-white via-blue-100 to-blue-300 bg-clip-text text-transparent">your essay?</span>
                </h1>
                <p className="mx-auto mt-6 max-w-2xl text-base leading-relaxed text-balance text-slate-300 sm:text-lg">
                    Get AI feedback on your grammar, vocabulary and structure, with suggestions for your next draft.
                </p>
                <div className="mt-10 grid gap-5 md:grid-cols-2 lg:mt-14 lg:gap-7">
                    <section className="flex flex-col items-center justify-center rounded-3xl border border-white/15 bg-white/5 px-6 py-8 sm:p-10">
                        <FilePenLine aria-hidden className="text-blue-400" size={32} />
                        <h2 className="mt-5 text-2xl font-semibold tracking-tight sm:text-3xl">Review your essay</h2>
                        <p className="mt-4 max-w-sm pb-7 leading-7 text-balance text-slate-300">
                            Paste your draft and add the assignment question for a full assessment.
                        </p>
                        <Link
                            className="inline-flex items-center gap-3 rounded-full bg-blue-600 px-6 py-3 font-semibold hover:bg-blue-700"
                            href={auth.user ? route('dashboard', { section: 'essay-review' }) : route('register')}
                        >
                            {auth.user ? 'Start a review' : 'Create an account'}
                            <ArrowRight size={16} />
                        </Link>
                    </section>
                    <section className="rounded-3xl border border-white/15 bg-white/5 p-6 text-left sm:p-9">
                        <div className="flex items-center justify-between gap-3">
                            <h2 className="text-xl font-semibold">Sample feedback</h2>
                            <strong className="text-teal-300">48 / 60</strong>
                        </div>
                        <p className="my-5 border-y border-white/10 py-5 text-lg leading-8">
                            Online classes <del className="text-rose-300">gives</del> <ins className="text-teal-300">give</ins> students more time to
                            study.
                        </p>
                        <p className="text-slate-300">“Classes” is plural, so use “give”. Add an example of how students use the time they save.</p>
                        <p className="mt-5 text-sm text-blue-200">Task fulfilment 16/20 · Language 15/20 · Organisation 17/20</p>
                    </section>
                </div>
            </main>
        </div>
    );
}
