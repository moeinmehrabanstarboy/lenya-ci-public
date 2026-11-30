import { Head } from '@inertiajs/react';

import PersonalFinanceDemo from '@/components/personal-finance/PersonalFinanceDemo';

export default function PersonalFinanceIndex() {
    return (
        <>
            <Head title="امور مالی شخصی" />
            <PersonalFinanceDemo />
        </>
    );
}
