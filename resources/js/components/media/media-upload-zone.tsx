import {
    useEffect,
    useId,
    useMemo,
    useState,
    type ChangeEvent,
    type DragEvent,
} from 'react';
import {
    FileImage,
    FileText,
    LoaderCircle,
    RotateCcw,
    Trash2,
    UploadCloud,
} from 'lucide-react';

type PreviewItem = { file: File; url: string };

type MediaUploadZoneProps = {
    id?: string;
    title: string;
    description?: string;
    accept: string;
    files: File[];
    onFilesChange: (files: File[]) => void;
    multiple?: boolean;
    maxFiles?: number;
    maxSizeBytes?: number;
    disabled?: boolean;
    required?: boolean;
    uploading?: boolean;
    progress?: number | null;
    error?: string | null;
    onRetry?: () => void;
    compact?: boolean;
    className?: string;
};

function fileSignature(file: File): string {
    return file.name + ':' + file.size + ':' + file.lastModified;
}

function matchesAccept(file: File, accept: string): boolean {
    const rules = accept.split(',').map((rule) => rule.trim().toLowerCase()).filter(Boolean);
    const extension = file.name.includes('.')
        ? '.' + (file.name.split('.').pop() ?? '').toLowerCase()
        : '';

    return rules.some((rule) => {
        if (rule.startsWith('.')) return extension === rule;
        if (rule.endsWith('/*')) return file.type.startsWith(rule.slice(0, -1));
        return file.type === rule;
    });
}

function formatSize(bytes: number): string {
    if (bytes < 1024 * 1024) {
        return Math.max(1, Math.round(bytes / 1024)).toLocaleString('fa-IR') + ' کیلوبایت';
    }

    return (bytes / 1024 / 1024).toLocaleString('fa-IR', { maximumFractionDigits: 1 }) + ' مگابایت';
}

export default function MediaUploadZone({
    id,
    title,
    description,
    accept,
    files,
    onFilesChange,
    multiple = false,
    maxFiles = multiple ? 20 : 1,
    maxSizeBytes = 10 * 1024 * 1024,
    disabled = false,
    required = false,
    uploading = false,
    progress = null,
    error = null,
    onRetry,
    compact = false,
    className = '',
}: MediaUploadZoneProps) {
    const generatedId = useId();
    const inputId = id ?? 'lenya-media-' + generatedId.replace(/:/g, '');
    const [dragging, setDragging] = useState(false);
    const [localError, setLocalError] = useState<string | null>(null);
    const [previews, setPreviews] = useState<PreviewItem[]>([]);
    const fileSelectionKey = files.map(fileSignature).join('|');
    const stableFiles = useMemo(() => files, [fileSelectionKey]);

    useEffect(() => {
        const nextPreviews = stableFiles
            .filter((file) => file.type.startsWith('image/'))
            .map((file) => ({ file, url: URL.createObjectURL(file) }));

        setPreviews(nextPreviews);

        return () => {
            nextPreviews.forEach(({ url }) => URL.revokeObjectURL(url));
        };
    }, [stableFiles]);

    function addFiles(incoming: File[]) {
        if (disabled || uploading || incoming.length === 0) return;

        setLocalError(null);
        const accepted: File[] = [];
        const rejected: string[] = [];

        for (const file of incoming) {
            if (!matchesAccept(file, accept)) {
                rejected.push('«' + file.name + '»: قالب پشتیبانی نمی‌شود.');
                continue;
            }

            if (file.size < 1 || file.size > maxSizeBytes) {
                rejected.push('«' + file.name + '»: حجم فایل از محدودیت مجاز بیشتر است یا فایل خالی است.');
                continue;
            }

            accepted.push(file);
        }

        const base = multiple ? files : [];
        const seen = new Set(base.map(fileSignature));
        const unique = accepted.filter((file) => {
            const signature = fileSignature(file);
            if (seen.has(signature)) return false;
            seen.add(signature);
            return true;
        });
        const available = Math.max(0, maxFiles - base.length);
        const additions = unique.slice(0, available);

        if (unique.length > additions.length) {
            rejected.push('حداکثر ' + maxFiles.toLocaleString('fa-IR') + ' فایل قابل انتخاب است.');
        }

        if (rejected.length) setLocalError(rejected.join(' '));
        if (additions.length) {
            onFilesChange(multiple ? [...base, ...additions] : additions.slice(0, 1));
        }
    }

    function handleInputChange(event: ChangeEvent<HTMLInputElement>) {
        addFiles(Array.from(event.currentTarget.files ?? []));
        event.currentTarget.value = '';
    }

    function handleDrop(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();
        setDragging(false);
        addFiles(Array.from(event.dataTransfer.files ?? []));
    }

    const visibleError = localError || error;
    const canRetry = Boolean(onRetry && files.length && visibleError && !uploading);

    return (
        <section
            className={
                'lenya-media-uploader ' +
                (compact ? 'lenya-media-uploader--compact ' : '') +
                (dragging ? 'is-dragging ' : '') +
                (disabled ? 'is-disabled ' : '') +
                className
            }
            aria-label={title}
        >
            <input
                id={inputId}
                className="lenya-media-uploader__input"
                type="file"
                accept={accept}
                multiple={multiple}
                aria-required={required}
                disabled={disabled || uploading}
                onChange={handleInputChange}
                aria-label={title}
                aria-invalid={Boolean(visibleError)}
                aria-describedby={visibleError ? inputId + '-error' : inputId + '-formats'}
            />

            <div
                className="lenya-media-uploader__dropzone"
                onDragEnter={(event) => {
                    event.preventDefault();
                    if (!disabled && !uploading) setDragging(true);
                }}
                onDragOver={(event) => {
                    event.preventDefault();
                    if (!disabled && !uploading) setDragging(true);
                }}
                onDragLeave={(event) => {
                    if (event.currentTarget.contains(event.relatedTarget as Node | null)) return;
                    setDragging(false);
                }}
                onDrop={handleDrop}
            >
                <div className="lenya-media-uploader__symbol" aria-hidden="true">
                    {uploading ? (
                        <LoaderCircle className="lenya-media-uploader__spinner" />
                    ) : (
                        <UploadCloud />
                    )}
                </div>
                <div className="lenya-media-uploader__copy">
                    <strong>{uploading ? 'در حال آماده‌سازی رسانه‌ها' : title}</strong>
                    <p>
                        {description ??
                            (multiple
                                ? 'فایل‌ها را اینجا رها کنید یا برای انتخاب چند فایل کلیک کنید.'
                                : 'فایل را اینجا رها کنید یا برای انتخاب کلیک کنید.')}
                    </p>
                    <small>
                        {multiple
                            ? 'حداکثر ' + maxFiles.toLocaleString('fa-IR') + ' فایل · ' + formatSize(maxSizeBytes) + ' برای هر فایل'
                            : 'حداکثر ' + formatSize(maxSizeBytes) + ' · انتخاب یک فایل'}
                    </small>
                </div>
                <label
                    htmlFor={inputId}
                    className="lenya-media-uploader__browse"
                    aria-disabled={disabled || uploading}
                >
                    انتخاب فایل{multiple ? 'ها' : ''}
                </label>
                <span id={inputId + '-formats'} className="lenya-media-uploader__formats">
                    {accept
                        .split(',')
                        .map((item) => item.trim().replace('.', '').replace('image/', '').toUpperCase())
                        .filter((item) => item && !item.includes('*'))
                        .filter((item, index, list) => list.indexOf(item) === index)
                        .join(' · ')}
                </span>
            </div>

            {files.length > 0 && (
                <div className="lenya-media-uploader__queue">
                    <div className="lenya-media-uploader__queue-heading">
                        <span>{files.length.toLocaleString('fa-IR')} فایل انتخاب‌شده</span>
                        {uploading ? (
                            <span className="lenya-media-uploader__live" role="status">
                                <LoaderCircle className="size-3.5" />
                                در حال ارسال
                            </span>
                        ) : (
                            <span>آماده بارگذاری</span>
                        )}
                    </div>
                    <ul className="lenya-media-uploader__files">
                        {files.map((file, index) => {
                            const preview = previews.find((item) => item.file === file);

                            return (
                                <li
                                    className="lenya-media-uploader__file"
                                    key={fileSignature(file) + ':' + index}
                                    style={{ animationDelay: Math.min(index, 8) * 45 + 'ms' }}
                                >
                                    <span className="lenya-media-uploader__thumbnail">
                                        {preview ? (
                                            <img src={preview.url} alt="" />
                                        ) : file.type.startsWith('image/') ? (
                                            <FileImage aria-hidden="true" />
                                        ) : (
                                            <FileText aria-hidden="true" />
                                        )}
                                    </span>
                                    <span className="lenya-media-uploader__file-copy">
                                        <strong title={file.name}>{file.name}</strong>
                                        <small>{formatSize(file.size)}</small>
                                    </span>
                                    <span className="lenya-media-uploader__file-state" aria-hidden="true">
                                        {uploading ? (
                                            <LoaderCircle className="lenya-media-uploader__spinner" />
                                        ) : (
                                            <span className="lenya-media-uploader__ready-dot" />
                                        )}
                                    </span>
                                    <button
                                        type="button"
                                        className="lenya-media-uploader__remove"
                                        aria-label={'حذف ' + file.name + ' از فهرست'}
                                        disabled={disabled || uploading}
                                        onClick={() =>
                                            onFilesChange(files.filter((_, fileIndex) => fileIndex !== index))
                                        }
                                    >
                                        <Trash2 aria-hidden="true" />
                                    </button>
                                </li>
                            );
                        })}
                    </ul>
                </div>
            )}

            {uploading && (
                <div
                    className="lenya-media-uploader__progress"
                    role="progressbar"
                    aria-label="پیشرفت بارگذاری رسانه"
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-valuenow={progress ?? undefined}
                >
                    <span
                        className={progress === null ? 'is-indeterminate' : ''}
                        style={progress === null ? undefined : { width: Math.max(0, Math.min(100, progress)) + '%' }}
                    />
                </div>
            )}

            {visibleError && (
                <div className="lenya-media-uploader__error" id={inputId + '-error'} role="alert">
                    <span>{visibleError}</span>
                    {canRetry && (
                        <button type="button" onClick={onRetry}>
                            <RotateCcw aria-hidden="true" />
                            تلاش دوباره
                        </button>
                    )}
                </div>
            )}
        </section>
    );
}
