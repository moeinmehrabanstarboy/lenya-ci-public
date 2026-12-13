import { useState } from 'react';
import { Head } from '@inertiajs/react';
import {
    AudioLines,
    BrainCircuit,
    Command,
    Settings,
    Sparkles,
    Mic,
    MessageCircle,
    UserRound,
    Workflow,
    Wrench,
    type LucideIcon,
} from 'lucide-react';

import AssistantChat from '@/components/ai/assistant-chat';
import type { AiExperienceMode } from '@/lib/ai/types';

import './lenya-ai-experience.css';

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
    { key: 'assistant', label: 'دستیار هوشمند', icon: Sparkles },
    { key: 'tools', label: 'ابزارها و دستورات', icon: Wrench },
    { key: 'memory', label: 'حافظه و دانش', icon: BrainCircuit },
    { key: 'automation', label: 'اتوماسیون و گردش کار', icon: Workflow },
    {
        key: 'settings',
        label: 'تنظیمات و شخصی‌سازی',
        icon: Settings,
        href: '/settings/appearance',
    },
];

export default function LenyaAiExperience() {
    const [mode, setMode] = useState<AiExperienceMode>('text');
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
                        <a href="/ai" className="lenya-ai-experience__brand">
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
                        </a>

                        <nav
                            className="lenya-ai-experience__navigation"
                            aria-label="بخش‌های دستیار"
                        >
                            {navigationItems.map((item) => {
                                const Icon = item.icon;
                                const isActive =
                                    navigationSection === item.key;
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
                                    <a
                                        key={item.key}
                                        href={item.href}
                                        className={className}
                                        aria-current={
                                            isActive ? 'page' : undefined
                                        }
                                    >
                                        {content}
                                    </a>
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

                        <a
                            href="/settings/profile"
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
                        </a>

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
                        <div
                            className="lenya-ai-experience__character"
                            data-speaking={audioLevel > 0.06 ? 'true' : 'false'}
                            aria-hidden="true"
                        >
                            <div className="lenya-ai-experience__character-orbit lenya-ai-experience__character-orbit--outer" />
                            <div className="lenya-ai-experience__character-orbit lenya-ai-experience__character-orbit--inner" />
                            <svg
                                className="lenya-ai-experience__character-art"
                                viewBox="0 0 420 540"
                                role="presentation"
                            >
                                <defs>
                                    <linearGradient
                                        id="faki-shoulders"
                                        x1="0"
                                        y1="0"
                                        x2="1"
                                        y2="1"
                                    >
                                        <stop offset="0%" stopColor="#283b80" />
                                        <stop
                                            offset="55%"
                                            stopColor="#101e4d"
                                        />
                                        <stop
                                            offset="100%"
                                            stopColor="#07132e"
                                        />
                                    </linearGradient>
                                    <linearGradient
                                        id="faki-face"
                                        x1="0"
                                        y1="0"
                                        x2="1"
                                        y2="1"
                                    >
                                        <stop offset="0%" stopColor="#f4d5c7" />
                                        <stop
                                            offset="100%"
                                            stopColor="#b77e83"
                                        />
                                    </linearGradient>
                                    <linearGradient
                                        id="faki-hair"
                                        x1="0"
                                        y1="0"
                                        x2="1"
                                        y2="1"
                                    >
                                        <stop offset="0%" stopColor="#182653" />
                                        <stop
                                            offset="100%"
                                            stopColor="#080e23"
                                        />
                                    </linearGradient>
                                    <radialGradient id="faki-light">
                                        <stop
                                            offset="0%"
                                            stopColor="#7b59ff"
                                            stopOpacity=".42"
                                        />
                                        <stop
                                            offset="100%"
                                            stopColor="#268dff"
                                            stopOpacity="0"
                                        />
                                    </radialGradient>
                                </defs>
                                <ellipse
                                    cx="210"
                                    cy="500"
                                    rx="166"
                                    ry="30"
                                    fill="#020817"
                                    opacity=".6"
                                />
                                <ellipse
                                    cx="210"
                                    cy="276"
                                    rx="190"
                                    ry="210"
                                    fill="url(#faki-light)"
                                />
                                <path
                                    d="M36 540c8-96 67-154 174-154s166 58 174 154H36Z"
                                    fill="url(#faki-shoulders)"
                                    stroke="#6579d7"
                                    strokeOpacity=".48"
                                    strokeWidth="3"
                                />
                                <path
                                    d="M150 360c6 44 24 68 60 68s54-24 60-68l-19-40h-82l-19 40Z"
                                    fill="url(#faki-face)"
                                />
                                <path
                                    d="M111 161c0-91 43-132 99-132 72 0 112 49 112 135v91c0 97-47 150-112 150-65 0-112-53-112-150v-94Z"
                                    fill="url(#faki-face)"
                                />
                                <path
                                    d="M106 189c-15-108 27-166 104-166 77 0 124 48 116 156-13-31-31-47-58-61-36 32-89 44-162 40Z"
                                    fill="url(#faki-hair)"
                                />
                                <path
                                    d="M111 177c-16 30-20 67-10 102 7-14 16-23 27-28l-3-69-14-5Zm205-1c16 30 20 67 10 102-7-14-16-23-27-28l3-69 14-5Z"
                                    fill="#101a3c"
                                />
                                <path
                                    d="M145 218c17-11 34-11 50-1m30 0c17-11 34-11 50 1"
                                    fill="none"
                                    stroke="#4b3546"
                                    strokeLinecap="round"
                                    strokeWidth="8"
                                />
                                <path
                                    d="M153 240c10-7 21-7 31 0m55 0c10-7 21-7 31 0"
                                    fill="none"
                                    stroke="#111a33"
                                    strokeLinecap="round"
                                    strokeWidth="7"
                                />
                                <path
                                    d="M208 246c-3 24-9 43-15 54 9 7 19 8 29 1"
                                    fill="none"
                                    stroke="#9e6670"
                                    strokeLinecap="round"
                                    strokeWidth="5"
                                />
                                <g className="lenya-ai-experience__character-mouth">
                                    <path
                                        d="M180 323c18 11 42 11 60 0"
                                        fill="none"
                                        stroke="#6b3547"
                                        strokeLinecap="round"
                                        strokeWidth="7"
                                    />
                                    <ellipse
                                        cx="210"
                                        cy="324"
                                        rx="19"
                                        ry="2"
                                        fill="#f3d9d4"
                                        className="lenya-ai-experience__character-mouth-open"
                                    />
                                </g>
                                <path
                                    d="M140 390c18 26 42 39 70 39s52-13 70-39"
                                    fill="none"
                                    stroke="#66b8ff"
                                    strokeOpacity=".7"
                                    strokeWidth="4"
                                />
                                <path
                                    d="M75 540c16-65 57-104 135-104s119 39 135 104"
                                    fill="none"
                                    stroke="#9c7dff"
                                    strokeOpacity=".75"
                                    strokeWidth="3"
                                />
                            </svg>
                        </div>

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
                                onClick={() => setMode('voice-message')}
                            >
                                <Mic aria-hidden="true" />
                                <span>پیام صوتی</span>
                            </button>
                            <button
                                type="button"
                                className={`lenya-ai-experience__mode-button ${mode === 'text' ? 'is-active' : ''}`}
                                aria-pressed={mode === 'text'}
                                onClick={() => setMode('text')}
                            >
                                <MessageCircle aria-hidden="true" />
                                <span>متن</span>
                            </button>
                            <button
                                type="button"
                                className={`lenya-ai-experience__mode-button ${mode === 'live-voice' ? 'is-active' : ''}`}
                                aria-pressed={mode === 'live-voice'}
                                onClick={() => setMode('live-voice')}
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
                            experienceMode={mode}
                            navigationSection={navigationSection}
                            onAudioLevel={setAudioLevel}
                            onAssistantTextChange={setAssistantResponseText}
                        />
                    </aside>
                </div>
            </main>
        </>
    );
}
