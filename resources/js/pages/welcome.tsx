import { Head } from '@inertiajs/react';
import Header from '@/components/landing/header';
import Hero from '@/components/landing/hero';

interface WelcomeProps {
    canRegister?: boolean;
}

export default function Welcome({ canRegister = true }: WelcomeProps) {
    return (
        <>
            <Head title="صفحه اصلی" />

            <Header canRegister={canRegister} />

            <main className="landing-page">
                <Hero canRegister={canRegister} />
            </main>
        </>
    );
}
