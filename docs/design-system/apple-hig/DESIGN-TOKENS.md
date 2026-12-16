# Design Tokens

## قانون مصرف
از توکن‌های `--lenya-*` برای UI مهاجرت‌یافته استفاده کن. رنگ‌ها و متغیرهای عمومی فعلی Tailwind/shadcn در این مرحله بازتعریف نمی‌شوند. مقادیر زیر پایه اولیه‌اند و قبل از نهایی‌شدن با کنتراست، صفحه واقعی و تم تاریک سنجیده می‌شوند.

## رنگ‌ها
| Token | Light | Dark | معنا |
|---|---|---|---|
| `--lenya-color-canvas` | `var(--background)` | inherited | بوم صفحه |
| `--lenya-color-surface` | `var(--card)` | inherited | سطح اصلی |
| `--lenya-color-surface-secondary` | `var(--muted)` | inherited | سطح ثانویه |
| `--lenya-color-content` | `var(--foreground)` | inherited | متن اصلی |
| `--lenya-color-content-secondary` | `var(--muted-foreground)` | inherited | متن کم‌اهمیت |
| `--lenya-color-border` | `var(--border)` | inherited | مرزها |
| `--lenya-color-interactive` | `oklch(0.54 0.18 255)` | `oklch(0.72 0.14 255)` | لینک و کنترل تعاملی |
| `--lenya-color-interactive-hover` | `oklch(0.47 0.18 255)` | `oklch(0.79 0.12 255)` | hover/focus feedback |
| `--lenya-color-interactive-soft` | `oklch(0.96 0.025 255)` | `oklch(0.27 0.035 255)` | سطح انتخاب |
| `--lenya-color-success` | `oklch(0.53 0.14 151)` | `oklch(0.72 0.13 151)` | موفقیت |
| `--lenya-color-warning` | `oklch(0.68 0.14 77)` | `oklch(0.8 0.13 77)` | هشدار |
| `--lenya-color-danger` | `var(--destructive)` | inherited | تخریب/خطا |

رنگ به‌تنهایی نباید تنها حامل معنا باشد؛ متن، آیکون، label یا الگوی بصری هم لازم است.

## Typography
| Token | مقدار پایه |
|---|---:|
| `--lenya-font-family` | `'yekan', ui-sans-serif, system-ui, sans-serif` |
| `--lenya-font-size-caption` | 12px |
| `--lenya-font-size-label` | 13px |
| `--lenya-font-size-body` | 15px |
| `--lenya-font-size-title` | 20px |
| `--lenya-line-height-body` | 1.85 |
| `--lenya-line-height-heading` | 1.5 |
| `--lenya-letter-spacing-tight` | -0.01em; only for suitable Latin/short labels, not Persian body text |

برای مقدار مالی/شناسه، tabular numerals در محل مناسب بررسی شود. Letter spacing فارسی به‌صورت پیش‌فرض منفی نشود.

## Opacity, Blur & Icons
| Token | مقدار | استفاده |
|---|---:|---|
| `--lenya-opacity-muted` | 0.72 | محتوای ثانویه در صورت نیاز و با حفظ کنتراست |
| `--lenya-opacity-disabled` | 0.48 | فقط کنترل غیرفعال؛ نه متن ضروری |
| `--lenya-blur-overlay` | 10px | overlay محدود و اختیاری؛ نه سطح محتوا |
| `--lenya-icon-size-sm` | 16px | آیکون کوچک |
| `--lenya-icon-size-md` | 20px | کنترل معمول |
| `--lenya-icon-size-lg` | 24px | کنترل برجسته |
| `--lenya-icon-size-xl` | 32px | نشانه بزرگ |

## Spacing
`--lenya-space-1..16` به ترتیب: 4، 8، 12، 16، 20، 24، 32، 40، 48 و 64 پیکسل.

## Shapes & Elevation
| Token | مقدار |
|---|---|
| `--lenya-radius-control` | 10px |
| `--lenya-radius-card` | 14px |
| `--lenya-radius-panel` | 16px |
| `--lenya-radius-sheet` | 20px |
| `--lenya-border-width` | 1px |
| `--lenya-shadow-raised` | سایه محدود 0 8px 26px -20px |

## Motion
| Token | مقدار |
|---|---|
| `--lenya-duration-instant` | 90ms |
| `--lenya-duration-fast` | 140ms |
| `--lenya-duration-standard` | 180ms |
| `--lenya-duration-enter` | 220ms |
| `--lenya-easing-standard` | cubic-bezier(0.2, 0.8, 0.2, 1) |
| `--lenya-easing-enter` | cubic-bezier(0.16, 1, 0.3, 1) |

## Breakpoints
| Token | مقدار | استفاده |
|---|---:|---|
| mobile | 640px | محدودیت موبایل |
| tablet | 768px | چیدمان تبلت |
| desktop | 1024px | Shell دسکتاپ |
| wide | 1280px | محتوای عریض |

## وضعیت
این‌ها نسخه پایه‌اند. نهایی‌سازی نیازمند بررسی کنتراست WCAG، فارسی، داده مالی، light/dark و نمایشگر واقعی است.
