import { useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import {
    AudioLines,
    Bot,
    Command,
    Grid2X2,
    Layers,
    Scissors,
    Settings,
    Mic,
    MessageCircle,
    UserRound,
    type LucideIcon,
} from 'lucide-react';

import AssistantChat from '@/components/ai/assistant-chat';
import FlameLivingAvatar from '@/components/ai/flame-living-avatar';
import type { FlameAssistantStatus } from '@/components/ai/flame-avatar-state';
import type { AiExperienceMode, AiFlameExpression } from '@/lib/ai/types';

import './lenya-ai-experience.css';
import './liquid-glass-ai.css';

type NavigationSection =
    | 'assistant'
    | 'tools'
    | 'memory'
    | 'automation'
    | 'settings';

const navigationItems: Array<{
    key: NavigationSection;
    label: string;
    icon: LucideIcon;
    href?: string;
}> = [
    { key: 'assistant', label: 'دستیار هوشمند', icon: Bot },
    { key: 'tools', label: 'ابزارها و دستورات', icon: Grid2X2 },
    { key: 'memory', label: 'حافظه و دانش', icon: Layers },
    { key: 'automation', label: 'اتوماسیون و گردش کار', icon: Scissors },
    {
        key: 'settings',
        label: 'تنظیمات و شخصی‌سازی',
        icon: Settings,
        href: '/settings/appearance',
    },
];

export default function LenyaAiExperience() {
    const [mode, setMode] = useState<AiExperienceMode>('text');
    const [flameAwake, setFlameAwake] = useState(false);
    const [assistantStatus, setAssistantStatus] =
        useState<FlameAssistantStatus>('ready');
    const [assistantExpression, setAssistantExpression] =
        useState<AiFlameExpression | null>(null);
    const [navigationSection, setNavigationSection] =
        useState<NavigationSection>('assistant');
    const [audioLevel, setAudioLevel] = useState(0);
    const [assistantResponseText, setAssistantResponseText] = useState('');
    const assistantBubbleContent =
        mode === 'voice-message'
            ? 'برای ضبط پیام صوتی، میکروفون را نگه دار.'
            : mode === 'live-voice'
              ? 'برای شروع گفت‌وگوی زنده، میکروفون را فعال کن.'
              : assistantResponseText.trim() ||
                'من فاکی هستم.\nچه کاری از دستم برمیاد؟';

    return (
        <>
            <Head title="فاکی | دستیار هوشمند Lenya" />

            <main
                className="lenya-ai-experience dark"
                dir="rtl"
                aria-label="محیط هوشمند Lenya"
            >
                <div className="lenya-ai-experience__frame">
                    <aside
                        className="lenya-ai-experience__sidebar"
                        aria-label="ناوبری Lenya"
                    >
                        <Link
                            href="/ai"
                            prefetch
                            className="lenya-ai-experience__brand"
                        >
                            <span
                                className="lenya-ai-experience__brand-mark"
                                aria-hidden="true"
                            >
                                L
                            </span>
                            <span className="lenya-ai-experience__brand-copy">
                                <strong>Lenya</strong>
                                <small>Smart Assistant</small>
                            </span>
                        </Link>

                        <nav
                            className="lenya-ai-experience__navigation"
                            aria-label="بخش‌های دستیار"
                        >
                            {navigationItems.map((item) => {
                                const Icon = item.icon;
                                const isActive = navigationSection === item.key;
                                const className = [
                                    'lenya-ai-experience__nav-item',
                                    isActive ? 'is-active' : '',
                                ]
                                    .filter(Boolean)
                                    .join(' ');
                                const content = (
                                    <>
                                        <span className="lenya-ai-experience__nav-icon">
                                            <Icon
                                                aria-hidden="true"
                                                className="size-5"
                                            />
                                        </span>
                                        <span className="lenya-ai-experience__nav-label">
                                            {item.label}
                                        </span>
                                    </>
                                );

                                return item.href ? (
                                    <Link
                                        key={item.key}
                                        href={item.href}
                                        prefetch
                                        className={className}
                                        aria-current={
                                            isActive ? 'page' : undefined
                                        }
                                    >
                                        {content}
                                    </Link>
                                ) : (
                                    <button
                                        key={item.key}
                                        type="button"
                                        className={className}
                                        aria-pressed={isActive}
                                        onClick={() =>
                                            setNavigationSection(item.key)
                                        }
                                    >
                                        {content}
                                    </button>
                                );
                            })}
                        </nav>

                        <div className="lenya-ai-experience__sidebar-spacer" />

                        <Link
                            href="/settings/profile"
                            prefetch
                            className="lenya-ai-experience__profile"
                        >
                            <span className="lenya-ai-experience__profile-avatar">
                                <UserRound
                                    aria-hidden="true"
                                    className="size-5"
                                />
                            </span>
                            <span className="lenya-ai-experience__profile-copy">
                                <strong>حساب کاربری</strong>
                                <small>فضای شخصی Lenya</small>
                            </span>
                            <Command
                                aria-hidden="true"
                                className="lenya-ai-experience__profile-action"
                            />
                        </Link>

                        <div className="lenya-ai-experience__connection">
                            <span className="lenya-ai-experience__connection-indicator" />
                            <span>
                                <strong>محیط خصوصی</strong>
                                <small>اتصال از طریق زیرساخت پروژه</small>
                            </span>
                        </div>
                    </aside>

                    <section
                        className="lenya-ai-experience__stage"
                        aria-label="شخصیت دیجیتال فاکی، دستیار هوشمند Lenya"
                        data-speaking={audioLevel > 0.06 ? 'true' : 'false'}
                    >
                        <FlameLivingAvatar
                            active={flameAwake}
                            status={flameAwake ? assistantStatus : 'sleeping'}
                            variant="hero"
                            audioLevel={audioLevel}
                            expression={assistantExpression}
                            onFlameClick={() => {
                                if (flameAwake) {
                                    setAssistantExpression(null);
                                }
                                setFlameAwake((value) => !value);
                            }}
                            onMicrophoneClick={() => {
                                setFlameAwake(true);
                                setMode('voice-message');
                                setNavigationSection('assistant');
                            }}
                        />

                        <div
                            className="lenya-ai-experience__assistant-bubble"
                            dir="rtl"
                            aria-live="polite"
                            aria-atomic="true"
                            data-mode={mode}
                        >
                            <p>{assistantBubbleContent}</p>
                        </div>
                        <div
                            className="lenya-ai-experience__mode-dock"
                            role="group"
                            aria-label="انتخاب روش گفتگو"
                        >
                            <button
                                type="button"
                                className={`lenya-ai-experience__mode-button ${mode === 'voice-message' ? 'is-active' : ''}`}
                                aria-pressed={mode === 'voice-message'}
                                onClick={() => {
                                    setFlameAwake(true);
                                    setMode('voice-message');
                                }}
                            >
                                <Mic aria-hidden="true" />
                                <span>پیام صوتی</span>
                            </button>
                            <button
                                type="button"
                                className={`lenya-ai-experience__mode-button ${mode === 'text' ? 'is-active' : ''}`}
                                aria-pressed={mode === 'text'}
                                onClick={() => {
                                    setFlameAwake(true);
                                    setMode('text');
                                }}
                            >
                                <MessageCircle aria-hidden="true" />
                                <span>متن</span>
                            </button>
                            <button
                                type="button"
                                className={`lenya-ai-experience__mode-button ${mode === 'live-voice' ? 'is-active' : ''}`}
                                aria-pressed={mode === 'live-voice'}
                                onClick={() => {
                                    setFlameAwake(true);
                                    setMode('live-voice');
                                }}
                            >
                                <AudioLines aria-hidden="true" />
                                <span>مکالمه زنده</span>
                            </button>
                        </div>
                    </section>

                    <aside
                        className="lenya-ai-experience__chat-panel"
                        aria-label="پنل گفتگو"
                    >
                        <AssistantChat
                            variant="panel"
                            hideHeader
                            experienceMode={mode}
                            navigationSection={navigationSection}
                            onAudioLevel={setAudioLevel}
                            onAssistantTextChange={setAssistantResponseText}
                            onAssistantStatusChange={setAssistantStatus}
                            onAssistantExpressionChange={setAssistantExpression}
                        />
                    </aside>
                </div>
            </main>
        </>
    );
}
