import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Check, Sparkles } from 'lucide-react';

import FlameLivingAvatar from '@/components/ai/flame-living-avatar';
import type { FlameAvatarFigure } from '@/components/ai/flame-avatar-catalog';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';

import '../../../css/settings-avatar.css';

type AvatarOption = {
    key: FlameAvatarFigure;
    name: string;
    description: string;
};

type PageProps = {
    selectedAvatar: FlameAvatarFigure;
    avatarOptions: AvatarOption[];
};

export default function AvatarSettings() {
    const { selectedAvatar, avatarOptions } = usePage<PageProps>().props;
    const [draftAvatar, setDraftAvatar] = useState(selectedAvatar);
    const [saving, setSaving] = useState(false);
    const hasChanges = draftAvatar !== selectedAvatar;

    useEffect(() => {
        setDraftAvatar(selectedAvatar);
    }, [selectedAvatar]);

    function saveAvatar() {
        if (!hasChanges || saving) return;

        router.patch(
            '/settings/avatar',
            { flame_avatar_figure: draftAvatar },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <>
            <Head title="انتخاب آواتار" />
            <h1 className="sr-only">انتخاب آواتار دستیار</h1>

            <div className="lenya-avatar-settings" dir="rtl">
                <Heading
                    variant="small"
                    title="انتخاب آواتار"
                    description="شخصیتی را انتخاب کنید که در گفت‌وگوها همراه شما باشد."
                />

                <section
                    className="lenya-avatar-preview"
                    aria-label="پیش‌نمایش آواتار انتخاب‌شده"
                >
                    <div
                        className="lenya-avatar-preview__ambient"
                        aria-hidden="true"
                    />
                    <div className="lenya-avatar-preview__copy">
                        <span className="lenya-avatar-preview__eyebrow">
                            <Sparkles aria-hidden="true" />
                            شخصیت انتخابی شما
                        </span>
                        <h2>
                            {avatarOptions.find(
                                (option) => option.key === draftAvatar,
                            )?.name ?? 'شعله'}
                        </h2>
                        <p>
                            احساسات، حرکات طبیعی و واکنش‌های متنی روی همه
                            شخصیت‌ها فعال هستند.
                        </p>
                    </div>
                    <div className="lenya-avatar-preview__figure">
                        <FlameLivingAvatar
                            active
                            status="ready"
                            variant="hero"
                            showMicrophone={false}
                            figure={draftAvatar}
                            label="پیش‌نمایش زنده آواتار دستیار"
                        />
                    </div>
                </section>

                <section
                    className="lenya-avatar-gallery"
                    aria-labelledby="lenya-avatar-gallery-heading"
                >
                    <div className="lenya-avatar-gallery__heading">
                        <div>
                            <h2 id="lenya-avatar-gallery-heading">
                                شخصیت‌های Visi
                            </h2>
                            <p>
                                یکی از هفت شخصیت اصلی کتابخانه را انتخاب کنید.
                            </p>
                        </div>
                        <span>{avatarOptions.length} شخصیت</span>
                    </div>

                    <div className="lenya-avatar-gallery__grid">
                        {avatarOptions.map((option) => {
                            const selected = draftAvatar === option.key;

                            return (
                                <button
                                    key={option.key}
                                    type="button"
                                    className="lenya-avatar-option"
                                    data-selected={selected}
                                    aria-pressed={selected}
                                    onClick={() => setDraftAvatar(option.key)}
                                >
                                    <span
                                        className={`lenya-avatar-option__portrait lenya-avatar-option__portrait--${option.key}`}
                                        aria-hidden="true"
                                    >
                                        <span className="lenya-avatar-option__head" />
                                        <span className="lenya-avatar-option__body" />
                                    </span>
                                    <span className="lenya-avatar-option__copy">
                                        <strong>{option.name}</strong>
                                        <small>{option.description}</small>
                                    </span>
                                    <span
                                        className="lenya-avatar-option__check"
                                        aria-hidden="true"
                                    >
                                        {selected ? <Check /> : null}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </section>

                <div className="lenya-avatar-settings__footer">
                    <p role="status" aria-live="polite">
                        {hasChanges
                            ? 'انتخاب جدید هنوز ذخیره نشده است.'
                            : 'آواتار فعلی شما ذخیره شده است.'}
                    </p>
                    <Button
                        type="button"
                        onClick={saveAvatar}
                        disabled={!hasChanges || saving}
                    >
                        {saving ? 'در حال ذخیره…' : 'ذخیره آواتار'}
                    </Button>
                </div>
            </div>
        </>
    );
}

AvatarSettings.layout = {
    breadcrumbs: [
        {
            title: 'انتخاب آواتار',
            href: '/settings/avatar',
        },
    ],
};
