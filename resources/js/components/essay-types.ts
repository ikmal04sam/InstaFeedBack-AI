export type Guidance = { source: string; chunk: number | null; excerpt: string };
export type Issue = { type: string; message: string; offset?: number; length?: number; text?: string; replacements?: string[] };
export type EssayRow = {
    id: number;
    title: string;
    excerpt: string;
    word_count: number;
    score: number;
    score_max: number;
    score_percentage: number;
    created_at: string;
};
export type Previous = EssayRow & { content: string; components: Record<string, { score: number }>; same_rubric: boolean };
export type EssayResult = EssayRow & {
    content: string;
    task?: string | null;
    rating: number | null;
    rating_note: string | null;
    conversation: { id: number; answer: string; question: string; sources: Guidance[] }[];
    review_ms: number | null;
    sentence_count: number;
    level: string;
    analysis: {
        checks?: { matched: number; suggestions: number; warnings: string[] };
        references?: Guidance[];
        suggestion_evidence?: (string | null)[];
        source?: string;
        model?: string;
        rubric?: {
            version: string;
            name: string;
            provisional: boolean;
            total: number;
            maximum: number;
            total_band: string | null;
            components: Record<string, { name: string; score: number; maximum: number; band: string; feedback: string }>;
        };
        task_review?: {
            status: 'met' | 'partially_met' | 'not_met';
            base_score: number;
            requested_deduction: number;
            deduction: number;
            feedback: string[];
        };
        cefr?: {
            level: 'A1' | 'A2' | 'B1' | 'B2' | 'C1' | 'C2';
            explanation: string;
        };
        grammar: {
            source?: string;
            issue_count: number;
            issues?: Issue[];
        };
        vocabulary: {
            unique_words: number;
            lexical_diversity: number;
            repetition_rate?: number;
            repeated_words?: string[];
            feedback?: string[];
        };
        structure: {
            average_sentence_length?: number;
            paragraph_count?: number;
            transition_count?: number;
            issues?: string[];
            feedback?: string[];
        };
    };
    feedback: string[];
    suggestions: string[];
};

export const panel = 'min-w-0 rounded-2xl border bg-card text-card-foreground p-4 shadow-sm sm:p-6';
export const primary =
    'inline-flex items-center justify-center gap-2 rounded-full bg-blue-600 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60';
export const secondary =
    'inline-flex min-h-11 items-center justify-center gap-2 rounded-full border bg-background px-4 py-2 text-sm font-medium hover:bg-accent';
export const field =
    'block min-w-0 w-full min-h-11 rounded-xl border bg-background px-3 py-2.5 text-base md:text-sm focus:outline-2 focus:outline-blue-500';
export function scaleName(scale: number) {
    return scale === 60 ? 'Full assessment' : scale === 40 ? 'Provisional' : 'Legacy';
}
export const reviewUrl = (id: number) => route('dashboard', { section: 'essay-review', essay: id });
export const newEssay = () => route('dashboard', { section: 'essay-review' });
