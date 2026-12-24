import { Brand } from '@/components/brand';

interface AuthLayoutProps {
    children: React.ReactNode;
    name?: string;
    title?: string;
    description?: string;
}

export default function AuthSimpleLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="writing-backdrop flex min-h-svh flex-col items-center justify-center gap-7 px-4 py-8">
            <div className="text-xl text-white">
                <Brand />
            </div>
            <div className="bg-card text-card-foreground w-full max-w-md rounded-3xl border p-6 shadow-xl sm:p-9 [&_button[type=submit]]:rounded-full [&_button[type=submit]]:bg-blue-600 [&_button[type=submit]]:text-white [&_button[type=submit]]:hover:bg-blue-700">
                <div className="flex flex-col gap-8">
                    <div>
                        <div className="space-y-2 text-center">
                            <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                            <p className="text-muted-foreground text-center text-sm">{description}</p>
                        </div>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}
