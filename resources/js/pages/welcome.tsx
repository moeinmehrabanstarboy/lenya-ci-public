import { Head } from '@inertiajs/react';
import { AppContent } from '@/components/app-content';
import Header from '@/components/landing/header';
import Hero from '@/components/landing/hero';

interface WelcomeProps {
    canRegister?: boolean;
}

export default function Welcome({ canRegister = true }: WelcomeProps) {
    return (
        <AppContent variant="standalone">
            <>
                <Head title="صفحه اصلی" />
                <Header canRegister={canRegister} />
                <main className="landing-page">
                    <Hero canRegister={canRegister} />
                </main>
            </>
        </AppContent>
    );
}
