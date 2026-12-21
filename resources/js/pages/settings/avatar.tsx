import { useEffect, useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import { Check, Lock, Sparkles } from 'lucide-react';

import FlameLivingAvatar from '@/components/ai/flame-living-avatar';
import type { FlameAvatarFigure } from '@/components/ai/flame-avatar-catalog';
import Heading from '@/components/heading';
import { Button } from '@/components/ui/button';

import '../../../css/settings-avatar.css';
import { localeDirection, normalizeLocale, translate } from '@/lib/locale';

type AvatarOption = {
    key: FlameAvatarFigure;
    name: string;
    description: string;
    requiredXp: number;
    unlocked: boolean;
};

type PageProps = {
    selectedAvatar: FlameAvatarFigure;
    currentXp: number;
    avatarOptions: AvatarOption[];
};

const avatarNameKeys: Record<FlameAvatarFigure, string> = {
    keeper: 'avatar.figure.keeper.name',
    visitor: 'avatar.figure.visitor.name',
    sprout: 'avatar.figure.sprout.name',
    sentinel: 'avatar.figure.sentinel.name',
    lantern: 'avatar.figure.lantern.name',
    flame: 'avatar.figure.flame.name',
    warden: 'avatar.figure.warden.name',
};

const avatarDescriptionKeys: Record<FlameAvatarFigure, string> = {
    keeper: 'avatar.figure.keeper.description',
    visitor: 'avatar.figure.visitor.description',
    sprout: 'avatar.figure.sprout.description',
    sentinel: 'avatar.figure.sentinel.description',
    lantern: 'avatar.figure.lantern.description',
    flame: 'avatar.figure.flame.description',
    warden: 'avatar.figure.warden.description',
};

export default function AvatarSettings() {
    const {
        selectedAvatar,
        currentXp,
        avatarOptions,
        locale: localePreference,
    } = usePage<PageProps & { locale?: string }>().props;
    const locale = normalizeLocale(localePreference);
    const direction = localeDirection(locale);
    const numberFormatter = new Intl.NumberFormat(
        locale === 'fa' ? 'fa-IR' : locale,
    );
    const number = (value: number) => numberFormatter.format(value);
    const [draftAvatar, setDraftAvatar] = useState(selectedAvatar);
    const [saving, setSaving] = useState(false);
    const [saveError, setSaveError] = useState<string | null>(null);
    const hasChanges = draftAvatar !== selectedAvatar;
    const selectedOption = avatarOptions.find(
        (option) => option.key === draftAvatar,
    );

    useEffect(() => {
        setDraftAvatar(selectedAvatar);
    }, [selectedAvatar]);

    function saveAvatar() {
        if (!hasChanges || saving) return;

        setSaveError(null);
        router.patch(
            '/settings/avatar',
            { flame_avatar_figure: draftAvatar },
            {
                preserveScroll: true,
                onStart: () => setSaving(true),
                onError: (errors) => {
                    setSaveError(
                        errors.flame_avatar_figure ??
                            translate(locale, 'avatar.save.error'),
                    );
                },
                onSuccess: () => setSaveError(null),
                onFinish: () => setSaving(false),
            },
        );
    }

    return (
        <>
            <Head title={translate(locale, 'avatar.page.title')} />
            <h1 className="sr-only">
                {translate(locale, 'avatar.page.title')}
            </h1>

            <div className="lenya-avatar-settings" dir={direction}>
                <Heading
                    variant="small"
                    title={translate(locale, 'avatar.page.title')}
                    description={translate(
                        locale,
                        'avatar.heading.description',
                    )}
                />

                <section
                    className="lenya-avatar-preview"
                    aria-label={translate(locale, 'avatar.preview.aria')}
                >
                    <div
                        className="lenya-avatar-preview__ambient"
                        aria-hidden="true"
                    />
                    <div className="lenya-avatar-preview__copy">
                        <span className="lenya-avatar-preview__eyebrow">
                            <Sparkles aria-hidden="true" />
                            {translate(locale, 'avatar.selected')}
                        </span>
                        <h2>
                            {translate(
                                locale,
                                selectedOption
                                    ? avatarNameKeys[selectedOption.key]
                                    : 'avatar.figure.flame.name',
                            )}
                        </h2>
                        <p>{translate(locale, 'avatar.description')}</p>
                        <p className="mt-2 text-sm font-semibold text-primary">
                            {translate(locale, 'avatar.xp', {
                                xp: number(currentXp),
                            })}
                        </p>
                    </div>
                    <div className="lenya-avatar-preview__figure">
                        <FlameLivingAvatar
                            active
                            status="ready"
                            variant="hero"
                            showMicrophone={false}
                            figure={draftAvatar}
                            label={translate(locale, 'avatar.livePreview')}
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
                                {translate(locale, 'avatar.gallery.title')}
                            </h2>
                            <p>
                                {translate(
                                    locale,
                                    'avatar.gallery.description',
                                )}
                            </p>
                        </div>
                        <span>
                            {
                                avatarOptions.filter(
                                    (option) => option.unlocked,
                                ).length
                            }{' '}
                            {translate(locale, 'avatar.gallery.unlockedCount', {
                                unlocked: number(
                                    avatarOptions.filter(
                                        (option) => option.unlocked,
                                    ).length,
                                ),
                                total: number(avatarOptions.length),
                            })}
                        </span>
                    </div>

                    <div className="lenya-avatar-gallery__grid">
                        {avatarOptions.map((option) => {
                            const selected = draftAvatar === option.key;
                            const locked = !option.unlocked;

                            return (
                                <button
                                    key={option.key}
                                    type="button"
                                    className="lenya-avatar-option"
                                    data-selected={selected}
                                    data-locked={locked}
                                    aria-pressed={selected}
                                    aria-disabled={locked}
                                    disabled={locked}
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
                                        <strong>
                                            {translate(
                                                locale,
                                                avatarNameKeys[option.key],
                                            )}
                                        </strong>
                                        <small>
                                            {translate(
                                                locale,
                                                avatarDescriptionKeys[
                                                    option.key
                                                ],
                                            )}
                                        </small>
                                        <small
                                            className={
                                                locked
                                                    ? 'text-muted-foreground'
                                                    : 'text-primary'
                                            }
                                        >
                                            {locked
                                                ? translate(
                                                      locale,
                                                      'avatar.requirement.locked',
                                                      {
                                                          xp: number(
                                                              option.requiredXp,
                                                          ),
                                                      },
                                                  )
                                                : option.requiredXp === 0
                                                  ? translate(
                                                        locale,
                                                        'avatar.requirement.base',
                                                    )
                                                  : translate(
                                                        locale,
                                                        'avatar.requirement.unlocked',
                                                        {
                                                            xp: number(
                                                                option.requiredXp,
                                                            ),
                                                        },
                                                    )}
                                        </small>
                                    </span>
                                    <span
                                        className="lenya-avatar-option__check"
                                        aria-hidden="true"
                                    >
                                        {locked ? (
                                            <Lock />
                                        ) : selected ? (
                                            <Check />
                                        ) : null}
                                    </span>
                                </button>
                            );
                        })}
                    </div>
                </section>

                <div className="lenya-avatar-settings__footer">
                    <p role="status" aria-live="polite">
                        {saveError
                            ? saveError
                            : hasChanges
                              ? translate(locale, 'avatar.save.unsaved')
                              : translate(locale, 'avatar.save.saved')}
                    </p>
                    <Button
                        type="button"
                        onClick={saveAvatar}
                        disabled={!hasChanges || saving}
                    >
                        {saving
                            ? translate(locale, 'avatar.save.pending')
                            : translate(locale, 'avatar.save.action')}
                    </Button>
                </div>
            </div>
        </>
    );
}

AvatarSettings.layout = {
    breadcrumbs: [
        {
            title: 'avatar.page.title',
            href: '/settings/avatar',
        },
    ],
};
