import { Head } from '@inertiajs/react';
import {
    BrainCircuit,
    Command,
    Settings,
    Sparkles,
    UserRound,
    Workflow,
    Wrench,
} from 'lucide-react';

import AssistantChat from '@/components/ai/assistant-chat';

import './lenya-ai-experience.css';

const navigationItems = [
    { label: 'دستیار هوشمند', icon: Sparkles, active: true },
    { label: 'ابزارها و دستورات', icon: Wrench, active: false },
    { label: 'حافظه و دانش', icon: BrainCircuit, active: false },
    { label: 'اتوماسیون و گردش کار', icon: Workflow, active: false },
    { label: 'تنظیمات و شخصی‌سازی', icon: Settings, active: false },
];

export default function LenyaAiExperience() {
    return (
        <>
            <Head title="دستیار هوشمند Lenya" />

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
                        <a
                            href="/ai"
                            className="lenya-ai-experience__brand"
                            aria-label="Lenya Smart Assistant"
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
                        aria-label="شخصیت دیجیتال Lenya"
                    >
                        <img
                            className="lenya-ai-experience__reference"
                            src="/images/lenya-ai-experience-reference.webp"
                            alt=""
                            aria-hidden="true"
                            draggable={false}
                        />
                    </section>

                    <aside
                        className="lenya-ai-experience__chat-panel"
                        aria-label="پنل گفتگو"
                    >
                        <AssistantChat variant="panel" />
                    </aside>
                </div>
            </main>
        </>
    );
}
