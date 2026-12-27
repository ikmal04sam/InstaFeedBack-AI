import '../css/app.css';

import { clearDrafts } from '@/lib/draft-storage';
import { createInertiaApp, router } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { route as routeFn } from 'ziggy-js';
import { initializeTheme } from './hooks/use-appearance';

declare global {
    const route: typeof routeFn;
}

const appName = import.meta.env.VITE_APP_NAME === 'Laravel' ? 'InstaFeedback AI' : import.meta.env.VITE_APP_NAME || 'InstaFeedback AI';

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) => resolvePageComponent(`./pages/${name}.tsx`, import.meta.glob('./pages/**/*.tsx')),
    setup({ el, App, props }) {
        const writer = (page: { props: Record<string, unknown> }) => (page.props.auth as { user?: { id: number } | null } | undefined)?.user?.id;
        let current = writer(props.initialPage);
        router.on('navigate', ({ detail }) => {
            const next = writer(detail.page);
            if (current !== undefined && next !== current) {
                clearDrafts(current);
                router.flushAll();
            }
            current = next;
        });
        const root = createRoot(el);

        root.render(<App {...props} />);
    },
    progress: {
        color: '#3b82f6',
    },
});

// This will set light / dark mode on load...
initializeTheme();
