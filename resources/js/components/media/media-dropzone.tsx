import { useEffect, useId, useRef, useState, type DragEvent } from 'react';
import {
    FileImage,
    FileText,
    FileVideo,
    File as FileIcon,
    ImagePlus,
    UploadCloud,
    X,
} from 'lucide-react';

type Props = {
    id?: string;
    title: string;
    description?: string;
    accept: string;
    files: File[];
    onFilesChange: (files: File[]) => void;
    multiple?: boolean;
    maxFiles?: number;
    maxFileSize?: number;
    disabled?: boolean;
    uploading?: boolean;
    progress?: number | null;
    error?: string | null;
    className?: string;
};

function sizeLabel(bytes: number): string {
    if (bytes < 1024) return bytes.toLocaleString('fa-IR') + ' بایت';
    if (bytes < 1048576)
        return (
            (bytes / 1024).toLocaleString('fa-IR', {
                maximumFractionDigits: 1,
            }) + ' کیلوبایت'
        );
    return (
        (bytes / 1048576).toLocaleString('fa-IR', {
            maximumFractionDigits: 1,
        }) + ' مگابایت'
    );
}

function Preview({ file }: { file: File }) {
    const [url, setUrl] = useState<string | null>(null);
    useEffect(() => {
        if (!file.type.startsWith('image/')) return;
        const objectUrl = URL.createObjectURL(file);
        setUrl(objectUrl);
        return () => URL.revokeObjectURL(objectUrl);
    }, [file]);

    if (url)
        return <img src={url} alt="" className="media-upload-card__image" />;
    const Icon = file.type.startsWith('video/')
        ? FileVideo
        : file.type.startsWith('image/')
          ? FileImage
          : file.type.includes('pdf') ||
              file.type.includes('text') ||
              file.type.includes('word')
            ? FileText
            : FileIcon;
    return (
        <div className="media-upload-card__file-icon">
            <Icon className="size-7" />
        </div>
    );
}

export default function MediaDropzone({
    id: providedId,
    title,
    description,
    accept,
    files,
    onFilesChange,
    multiple = false,
    maxFiles = 10,
    maxFileSize = 10 * 1024 * 1024,
    disabled = false,
    uploading = false,
    progress = null,
    error = null,
    className = '',
}: Props) {
    const generatedId = useId();
    const controlId =
        providedId ??
        'media-dropzone-' + generatedId.replace(/[^a-zA-Z0-9_-]/g, '');
    const inputRef = useRef<HTMLInputElement>(null);
    const zoneRef = useRef<HTMLDivElement>(null);
    const [dragging, setDragging] = useState(false);
    const [validationMessage, setValidationMessage] = useState<string | null>(
        null,
    );
    const rules = accept
        .split(',')
        .map((rule) => rule.trim().toLowerCase())
        .filter(Boolean);

    function isAccepted(file: File): boolean {
        if (!rules.length) return true;
        const mime = file.type.toLowerCase();
        const ext = '.' + (file.name.split('.').pop() ?? '').toLowerCase();
        return rules.some((rule) =>
            rule.startsWith('.')
                ? ext === rule
                : rule.endsWith('/*')
                  ? mime.startsWith(rule.slice(0, -1))
                  : mime === rule,
        );
    }

    function addFiles(list: FileList | File[]) {
        if (disabled || uploading) return;
        const incoming = Array.from(list);
        const accepted: File[] = [];
        const rejected: string[] = [];
        for (const file of incoming) {
            if (!isAccepted(file))
                rejected.push(file.name + ': قالب فایل پشتیبانی نمی‌شود.');
            else if (file.size < 1 || file.size > maxFileSize)
                rejected.push(file.name + ': اندازه فایل بیش از حد مجاز است.');
            else accepted.push(file);
        }

        const candidates = multiple ? accepted : accepted.slice(0, 1);
        if (!multiple && accepted.length > 1) {
            rejected.push('در این بخش فقط یک فایل می‌توانید انتخاب کنید.');
        }

        const next = multiple ? [...files] : [];
        for (const file of candidates) {
            if (
                !next.some(
                    (item) =>
                        item.name === file.name &&
                        item.size === file.size &&
                        item.lastModified === file.lastModified,
                )
            )
                next.push(file);
        }
        if (next.length > maxFiles)
            rejected.push(
                'حداکثر ' +
                    maxFiles.toLocaleString('fa-IR') +
                    ' فایل مجاز است.',
            );
        onFilesChange(next.slice(0, maxFiles));
        setValidationMessage(rejected.slice(0, 2).join(' ') || null);
        if (inputRef.current) inputRef.current.value = '';
    }

    function drop(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();
        setDragging(false);
        if (event.dataTransfer.files.length) addFiles(event.dataTransfer.files);
    }

    const percentage =
        progress === null ? null : Math.max(0, Math.min(100, progress));

    return (
        <section className={'media-dropzone-wrap ' + className}>
            <div
                ref={zoneRef}
                className="media-dropzone"
                role="group"
                data-dragging={dragging}
                data-disabled={disabled || uploading}
                aria-label={title}
                onDragEnter={(event) => {
                    event.preventDefault();
                    if (!disabled && !uploading) setDragging(true);
                }}
                onDragOver={(event) => {
                    event.preventDefault();
                    event.dataTransfer.dropEffect = 'copy';
                }}
                onDragLeave={(event) => {
                    if (
                        !zoneRef.current?.contains(
                            event.relatedTarget as Node | null,
                        )
                    )
                        setDragging(false);
                }}
                onDrop={drop}
            >
                <input
                    ref={inputRef}
                    id={controlId + '-input'}
                    type="file"
                    accept={accept}
                    multiple={multiple}
                    disabled={disabled || uploading}
                    className="media-dropzone__input"
                    tabIndex={-1}
                    aria-hidden="true"
                    onChange={(event) =>
                        addFiles(event.currentTarget.files ?? [])
                    }
                />
                <div className="media-dropzone__content">
                    <div className="media-dropzone__symbol" aria-hidden="true">
                        <UploadCloud className="size-7" />
                        <span>
                            <ImagePlus className="size-4" />
                        </span>
                    </div>
                    <div className="min-w-0 flex-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h3 className="media-dropzone__title">{title}</h3>
                            {multiple && (
                                <span className="media-dropzone__pill">
                                    انتخاب چندگانه
                                </span>
                            )}
                        </div>
                        <p className="media-dropzone__description">
                            {description ??
                                'فایل‌ها را اینجا رها کنید یا از دستگاه انتخاب کنید.'}
                        </p>
                        <p className="media-dropzone__hint">
                            {(multiple
                                ? 'حداکثر ' +
                                  maxFiles.toLocaleString('fa-IR') +
                                  ' فایل'
                                : 'یک فایل') +
                                ' · حداکثر ' +
                                sizeLabel(maxFileSize)}
                        </p>
                    </div>
                    <button
                        type="button"
                        id={controlId}
                        className="media-dropzone__browse"
                        disabled={disabled || uploading}
                        onClick={() => inputRef.current?.click()}
                    >
                        <ImagePlus className="size-4" /> انتخاب فایل
                    </button>
                </div>
                {dragging && (
                    <div
                        className="media-dropzone__drag-hint"
                        aria-live="polite"
                    >
                        فایل‌ها را رها کنید تا به فهرست اضافه شوند
                    </div>
                )}
            </div>

            {(error || validationMessage) && (
                <p className="media-dropzone__error" role="alert">
                    {error || validationMessage}
                </p>
            )}

            {files.length > 0 && (
                <div
                    className="media-upload-queue"
                    aria-label="فهرست فایل‌های انتخاب‌شده"
                >
                    <div className="media-upload-queue__header">
                        <span className="font-bold">فایل‌های انتخاب‌شده</span>
                        <span className="media-upload-queue__count">
                            {files.length.toLocaleString('fa-IR')} فایل
                        </span>
                    </div>
                    <div className="media-upload-grid">
                        {files.map((file, index) => (
                            <article
                                key={
                                    file.name +
                                    '-' +
                                    file.size +
                                    '-' +
                                    file.lastModified +
                                    '-' +
                                    index
                                }
                                className="media-upload-card"
                            >
                                <div className="media-upload-card__preview">
                                    <Preview file={file} />
                                    <span className="media-upload-card__index">
                                        {(index + 1).toLocaleString('fa-IR')}
                                    </span>
                                    {!disabled && !uploading && (
                                        <button
                                            type="button"
                                            className="media-upload-card__remove"
                                            aria-label={'حذف ' + file.name}
                                            onClick={() =>
                                                onFilesChange(
                                                    files.filter(
                                                        (_, i) => i !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <X className="size-4" />
                                        </button>
                                    )}
                                </div>
                                <div className="media-upload-card__details">
                                    <p
                                        className="media-upload-card__name"
                                        title={file.name}
                                    >
                                        {file.name}
                                    </p>
                                    <p className="media-upload-card__size">
                                        {sizeLabel(file.size)}
                                    </p>
                                </div>
                            </article>
                        ))}
                    </div>
                    {uploading && percentage !== null && (
                        <div
                            className="media-upload-progress"
                            aria-live="polite"
                        >
                            <div className="flex justify-between gap-3 text-xs">
                                <span>در حال بارگذاری فایل‌ها</span>
                                <span>
                                    {percentage.toLocaleString('fa-IR')}٪
                                </span>
                            </div>
                            <div
                                className="media-upload-progress__track"
                                role="progressbar"
                                aria-label="پیشرفت بارگذاری فایل‌ها"
                                aria-valuemin={0}
                                aria-valuemax={100}
                                aria-valuenow={percentage}
                            >
                                <span
                                    style={{ width: String(percentage) + '%' }}
                                />
                            </div>
                        </div>
                    )}
                    {uploading && percentage === null && (
                        <p className="media-upload-queue__status" role="status">
                            در حال آماده‌سازی و بارگذاری…
                        </p>
                    )}
                </div>
            )}
        </section>
    );
}
