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
} from 'lucide-react';

import AssistantChat from '@/components/ai/assistant-chat';
import type { AiExperienceMode } from '@/lib/ai/types';

import './lenya-ai-experience.css';

const navigationItems = [
    { label: 'دستیار هوشمند', icon: Sparkles, active: true },
    { label: 'ابزارها و دستورات', icon: Wrench, active: false },
    { label: 'حافظه و دانش', icon: BrainCircuit, active: false },
    { label: 'اتوماسیون و گردش کار', icon: Workflow, active: false },
    { label: 'تنظیمات و شخصی‌سازی', icon: Settings, active: false },
];

export default function LenyaAiExperience() {
    const [mode, setMode] = useState<AiExperienceMode>('text');
    const [audioLevel, setAudioLevel] = useState(0);
    const [assistantResponseText, setAssistantResponseText] = useState('');
    const assistantBubbleContent =
        mode === 'voice-message'
            ? 'پیام صوتی آماده است؛ برای شروع ضبط، دکمه میکروفون را نگه دار.'
            : mode === 'live-voice'
              ? 'برای شروع مکالمه زنده، میکروفون را فعال کن.'
              : assistantResponseText.trim() ||
                'من فاکی، دستیار هوشمند لنیا هستم. چه کاری از دستم برمیاد؟';

    return (
        <>
            <Head title="فاکی | دستیار هوشمند Lenya" />

            <main
                className="lenya-ai-experience dark"
                dir="rtl"
                aria-label="محیط هوشمند Lenya"
            >
                <div className="lenya-ai-experience__frame">
                    <img
                        className="lenya-ai-experience__reference"
                        src="/images/lenya-ai-experience-reference.webp"
                        alt=""
                        aria-hidden="true"
                        draggable={false}
                    />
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

                        <nav className="lenya-ai-experience__navigation">
                            {navigationItems.map((item) => {
                                const Icon = item.icon;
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

                                return item.active ? (
                                    <a
                                        key={item.label}
                                        href="/ai"
                                        className="lenya-ai-experience__nav-item is-active"
                                        aria-current="page"
                                    >
                                        {content}
                                    </a>
                                ) : (
                                    <div
                                        key={item.label}
                                        className="lenya-ai-experience__nav-item"
                                        aria-disabled="true"
                                    >
                                        {content}
                                    </div>
                                );
                            })}
                        </nav>

                        <div className="lenya-ai-experience__sidebar-spacer" />

                        <div className="lenya-ai-experience__profile">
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
                        </div>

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
                        <svg
                            className="lenya-ai-experience__mouth"
                            viewBox="0 0 999 936"
                            preserveAspectRatio="none"
                            aria-hidden="true"
                        >
                            <g opacity={Math.min(0.9, audioLevel * 1.7)}>
                                <path
                                    d={`M 465 381 C 488 ${367 - audioLevel * 7} 541 ${367 - audioLevel * 7} 565 381 C 551 ${394 + audioLevel * 10} 483 ${394 + audioLevel * 10} 465 381 Z`}
                                    fill="#100f16"
                                />
                                <path
                                    d={`M 476 378 C 497 ${371 - audioLevel * 2} 536 ${371 - audioLevel * 2} 554 378 C 542 386 489 387 476 378 Z`}
                                    fill="#e8e8e7"
                                    opacity="0.92"
                                />
                            </g>
                        </svg>
                        <div
                            className="lenya-ai-experience__assistant-bubble"
                            dir="rtl"
                            aria-live="polite"
                            aria-atomic="true"
                            data-mode={mode}
                        >
                            <div className="lenya-ai-experience__assistant-bubble-header">
                                <strong>
                                    {mode === 'text' ? 'سلام!' : 'فاکی'}
                                </strong>
                            </div>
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
                            onAudioLevel={setAudioLevel}
                            onAssistantTextChange={setAssistantResponseText}
                        />
                    </aside>
                </div>
            </main>
        </>
    );
}
