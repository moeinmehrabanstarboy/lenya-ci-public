import { useEffect, useRef, useState, type KeyboardEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    KeyboardWedgeAdapter,
    MultiScanSession,
    isGs1InternalAi,
    prepareGs1ResolverValue,
} from '@/lib/universal-scanner-core.mjs';
import { formatDecimalAmount, sumDecimalAmounts } from '@/lib/finance';

export type ScanQueueItem = {
    id: string;
    identity: string;
    dedupeIdentity: string;
    productId: string | null;
    sku: string | null;
    name: string | null;
    barcode: string;
    lastBarcode: string;
    scannedValues: string[];
    scannedCodes: { value: string; format: string | null }[];
    remainingQuantity: string | null;
    gs1: Record<string, string> | null;
    serialized: boolean;
    matchedBy: string | null;
    format: string | null;
    source: string;
    status: 'matched' | 'unknown' | 'error';
    error: string | null;
    quantity: string;
};

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    workspaceId: number;
    title?: string;
    entityLabel?: string;
    resolveEndpoint?: string;
    duplicatePolicy?: 'increment' | 'separate' | 'ignore';
    quantityEnabled?: boolean;
    onApply: (items: ScanQueueItem[]) => void;
};

type CameraBarcodeDecoder = {
    detect: (
        source: HTMLVideoElement,
    ) => Promise<{ rawValue: string; format: string }[]>;
    dispose?: () => void;
};

type CameraOption = {
    deviceId: string;
    label: string;
};

type TorchTrackCapabilities = MediaTrackCapabilities & {
    torch?: boolean;
};

const CAMERA_DECODE_INTERVAL_MS = 120;
const RESOLVER_TIMEOUT_MS = 15000;
const MAX_PENDING_RESOLVER_REQUESTS = 16;
const MAX_RECENT_CAMERA_VALUES = 128;

const detectorFormat = (format: string, value: string): string | null => {
    if (value.startsWith(']C1')) return 'GS1-128';
    if (value.startsWith(']d2')) return 'GS1 DataMatrix';
    if (value.startsWith(']Q3')) return 'GS1 QR Code';
    if (value.startsWith(']e0')) return 'GS1 DataBar';
    if (value.includes('\x1d') || /^\(\d{2,4}\)/u.test(value)) return 'GS1';
    const key = format.toLowerCase().replace(/[^a-z0-9]/gu, '');
    const formats: Record<string, string> = {
        ean13: 'EAN-13',
        ean8: 'EAN-8',
        upca: 'UPC-A',
        upce: 'UPC-E',
        code128: 'Code 128',
        code39: 'Code 39',
        code93: 'Code 93',
        itf: 'ITF',
        itf14: 'ITF-14',
        gs1128: 'GS1-128',
        gs1: 'GS1',
        gs1datamatrix: 'GS1 DataMatrix',
        gs1qrcode: 'GS1 QR Code',
        databar: 'GS1 DataBar',
        databarexp: 'GS1 DataBar Expanded',
        databarexpanded: 'GS1 DataBar Expanded',
        databarltd: 'GS1 DataBar Limited',
        databarlimited: 'GS1 DataBar Limited',
        qrcode: 'QR Code',
        microqrcode: 'Micro QR Code',
        datamatrix: 'Data Matrix',
        pdf417: 'PDF417',
        aztec: 'Aztec',
    };
    return formats[key] ?? null;
};

const readableError = (payload: unknown, fallback: string): string => {
    if (payload && typeof payload === 'object') {
        const value = payload as { message?: unknown; errors?: unknown };
        if (typeof value.message === 'string' && value.message.trim())
            return value.message;
        if (value.errors && typeof value.errors === 'object') {
            const messages = Object.values(
                value.errors as Record<string, unknown>,
            )
                .flatMap((entry) => (Array.isArray(entry) ? entry : [entry]))
                .filter((entry): entry is string => typeof entry === 'string');
            if (messages.length) return messages.join(' · ');
        }
    }
    return fallback;
};

export default function UniversalScannerDialog({
    open,
    onOpenChange,
    workspaceId,
    title = 'اسکن یکپارچه کالا',
    entityLabel = 'کالا',
    resolveEndpoint,
    duplicatePolicy = 'increment',
    quantityEnabled = true,
    onApply,
}: Props) {
    const [source, setSource] = useState<'camera' | 'hid'>('camera');
    const [items, setItems] = useState<ScanQueueItem[]>([]);
    const [message, setMessage] = useState('');
    const [busy, setBusy] = useState(false);
    const [sessionPaused, setSessionPaused] = useState(false);
    const [cameraRunning, setCameraRunning] = useState(false);
    const [cameraSupported, setCameraSupported] = useState(true);
    const [cameraDevices, setCameraDevices] = useState<CameraOption[]>([]);
    const [selectedCameraId, setSelectedCameraId] = useState('');
    const [torchSupported, setTorchSupported] = useState(false);
    const [torchEnabled, setTorchEnabled] = useState(false);
    const [hidPreview, setHidPreview] = useState('');
    const [lastScan, setLastScan] = useState('');
    const [scannedCount, setScannedCount] = useState(0);
    const [quantityDrafts, setQuantityDrafts] = useState<
        Record<string, string>
    >({});
    const videoRef = useRef<HTMLVideoElement | null>(null);
    const streamRef = useRef<MediaStream | null>(null);
    const decoderRef = useRef<CameraBarcodeDecoder | null>(null);
    const frameRef = useRef<number | null>(null);
    const sessionRef = useRef<MultiScanSession | null>(null);
    const adapterRef = useRef(
        new KeyboardWedgeAdapter({
            minLength: 1,
            maxLength: 512,
            maxInterKeyDelayMs: 100,
            terminators: ['Enter', 'Tab'],
        }),
    );
    const recentCameraRef = useRef<Map<string, number>>(new Map());
    const pendingRef = useRef<Set<string>>(new Set());
    const resolverControllersRef = useRef<Set<AbortController>>(new Set());
    const cameraGenerationRef = useRef(0);
    const sessionGenerationRef = useRef(0);
    const lastDecodeAtRef = useRef(0);

    const syncSession = () => {
        const session = sessionRef.current;
        if (!session) return;
        setItems(session.queue as ScanQueueItem[]);
        setScannedCount(session.scannedCount);
    };

    const abortPendingResolvers = () => {
        resolverControllersRef.current.forEach((controller) =>
            controller.abort(),
        );
        resolverControllersRef.current.clear();
        pendingRef.current.clear();
    };

    const stopCamera = () => {
        cameraGenerationRef.current += 1;
        if (frameRef.current !== null) {
            window.cancelAnimationFrame(frameRef.current);
            frameRef.current = null;
        }
        streamRef.current?.getTracks().forEach((track) => track.stop());
        streamRef.current = null;
        setTorchSupported(false);
        setTorchEnabled(false);
        decoderRef.current?.dispose?.();
        decoderRef.current = null;
        if (videoRef.current) videoRef.current.srcObject = null;
        setCameraRunning(false);
    };

    const handleValue = async (
        rawValue: string,
        format: string | null,
        scanSource: 'camera' | 'hid',
    ) => {
        const requestSession = sessionRef.current;
        const requestGeneration = sessionGenerationRef.current;
        if (!requestSession || requestSession.status !== 'running') return;

        const value = rawValue.replace(/(?:\r\n|[\r\n])+$/u, '');
        if (!value || value.length > 512) {
            setMessage('مقدار دریافتی خالی یا بیش از حد طولانی است.');
            return;
        }
        const identity = (format ?? 'unknown') + '\u0000' + value;
        const now = Date.now();
        if (scanSource === 'camera') {
            const previous = recentCameraRef.current.get(identity);
            if (
                previous !== undefined &&
                now >= previous &&
                now - previous < 850
            )
                return;
            // Refresh insertion order for LRU-style eviction so a long
            // scan session cannot retain an unbounded set of unique values.
            recentCameraRef.current.delete(identity);
            recentCameraRef.current.set(identity, now);
            while (recentCameraRef.current.size > MAX_RECENT_CAMERA_VALUES) {
                const oldestIdentity = recentCameraRef.current
                    .keys()
                    .next().value;
                if (oldestIdentity === undefined) break;
                recentCameraRef.current.delete(oldestIdentity);
            }
        }

        let resolverValue = value;
        let internalAis: string[] = [];
        try {
            const prepared = prepareGs1ResolverValue(value, format);
            resolverValue = prepared.resolverValue ?? '';
            internalAis = prepared.internalAis;
        } catch {
            // Invalid GS1 element strings must never be sent as opaque payloads
            // to the resolver endpoint.
            setMessage(
                'ساختار GS1 معتبر نیست؛ کد را بررسی کنید و دوباره اسکن کنید.',
            );
            return;
        }

        if (internalAis.length > 0) {
            if (resolverValue === '') {
                const localResult = requestSession.add(
                    { value, format: format ?? undefined, source: scanSource },
                    {
                        status: 'unknown',
                        message:
                            'GS1 internal company data is retained locally.',
                    },
                    now,
                );
                if (
                    localResult.status === 'added' ||
                    localResult.status === 'unknown' ||
                    localResult.status === 'incremented'
                ) {
                    setLastScan(value);
                    syncSession();
                }
                if (localResult.status === 'queue-limit') {
                    setMessage(
                        'ظرفیت صف اسکن پر شده است؛ فیلدهای داخلی GS1 ارسال نشدند. ابتدا اقلام را اعمال یا حذف کنید.',
                    );
                } else if (
                    localResult.status === 'duplicate-ignored' ||
                    localResult.status === 'duplicate-frame'
                ) {
                    setMessage(
                        'این اسکن داخلی قبلاً در صف محلی دیده شده است؛ هیچ داده‌ای به سرویس شناسایی ارسال نشد.',
                    );
                } else if (localResult.status === 'inactive') {
                    setMessage(
                        'نشست اسکن بسته شده است؛ دادهٔ داخلی به سرور ارسال نشد.',
                    );
                } else {
                    setMessage(
                        'فیلدهای داخلی GS1 در صف محلی نگه داشته شدند و برای شناسایی سرور ارسال نشدند.',
                    );
                }
                return;
            }
        }

        if (pendingRef.current.has(identity)) return;
        if (pendingRef.current.size >= MAX_PENDING_RESOLVER_REQUESTS) {
            setMessage(
                'تعداد درخواست‌های شناسایی هم‌زمان به سقف رسیده است؛ پس از تکمیل درخواست‌های قبلی دوباره اسکن کنید.',
            );
            return;
        }
        pendingRef.current.add(identity);
        const requestController = new AbortController();
        resolverControllersRef.current.add(requestController);
        let timedOut = false;
        const timeoutId = window.setTimeout(() => {
            timedOut = true;
            requestController.abort();
        }, RESOLVER_TIMEOUT_MS);
        setBusy(true);
        setMessage('');

        try {
            const csrfToken = document.querySelector<HTMLMetaElement>(
                'meta[name="csrf-token"]',
            )?.content;
            const response = await fetch(
                resolveEndpoint ??
                    '/workspaces/' +
                        workspaceId +
                        '/operations/scanner/resolve',
                {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        ...(csrfToken ? { 'X-CSRF-TOKEN': csrfToken } : {}),
                    },
                    body: JSON.stringify({ value: resolverValue, format }),
                    signal: requestController.signal,
                },
            );
            const payload = (await response.json().catch(() => ({}))) as Record<
                string,
                unknown
            >;
            if (timedOut)
                throw new Error(
                    'پاسخ سرویس شناسایی بارکد بیش از حد طول کشید؛ دوباره تلاش کنید.',
                );
            if (!response.ok)
                throw new Error(
                    readableError(payload, 'شناسایی بارکد انجام نشد.'),
                );
            if (
                requestGeneration !== sessionGenerationRef.current ||
                sessionRef.current !== requestSession
            )
                return;
            const result = requestSession.add(
                { value, format: format ?? undefined, source: scanSource },
                payload,
                now,
            );
            if (
                result?.status === 'added' ||
                result?.status === 'unknown' ||
                result?.status === 'error' ||
                result?.status === 'incremented'
            ) {
                setLastScan(value);
                syncSession();
            }
            if (result?.status === 'unknown') {
                setMessage(
                    'این شناسه در فهرست ' +
                        entityLabel +
                        ' این فضای کاری پیدا نشد؛ می‌توانید آن را برای ثبت بررسی کنید.',
                );
            } else if (result?.status === 'error') {
                setMessage(
                    'این شناسه به ' +
                        entityLabel +
                        ' قابل استفاده‌ای متصل نیست.',
                );
            } else if (result?.status === 'duplicate-ignored') {
                setMessage(
                    result.line?.serialized
                        ? 'این شماره سریال قبلاً در صف ثبت شده است؛ تعداد آن افزایش نیافت.'
                        : 'این شناسه قبلاً در صف ثبت شده است.',
                );
            } else if (result?.status === 'queue-limit') {
                setMessage(
                    'ظرفیت صف اسکن پر شده است؛ ابتدا اقلام را اعمال یا حذف کنید.',
                );
            } else if (result?.status === 'quantity-limit') {
                setMessage(
                    'مقدار این قلم به سقف مجاز رسیده است؛ مقدار را بازبینی یا یک ردیف جداگانه ثبت کنید.',
                );
            }
        } catch (error) {
            if (
                requestGeneration !== sessionGenerationRef.current ||
                sessionRef.current !== requestSession
            )
                return;
            const errorText = timedOut
                ? 'پاسخ سرویس شناسایی بارکد بیش از حد طول کشید؛ دوباره تلاش کنید.'
                : error instanceof Error
                  ? error.message
                  : 'ارتباط با سرویس شناسایی بارکد برقرار نشد.';
            const result = requestSession.add(
                { value, format: format ?? undefined, source: scanSource },
                { status: 'error', message: errorText },
                now,
            );
            if (result?.status !== 'inactive') {
                setLastScan(value);
                syncSession();
            }
            setMessage(errorText);
        } finally {
            window.clearTimeout(timeoutId);
            resolverControllersRef.current.delete(requestController);
            if (
                requestGeneration === sessionGenerationRef.current &&
                sessionRef.current === requestSession
            ) {
                pendingRef.current.delete(identity);
                setBusy(pendingRef.current.size > 0);
            }
        }
    };

    const startCamera = async (requestedDeviceId?: string) => {
        if (sessionRef.current?.status !== 'running') {
            setMessage('برای راه‌اندازی دوربین ابتدا نشست اسکن را ادامه دهید.');
            return;
        }
        stopCamera();
        setMessage('');
        if (document.visibilityState === 'hidden') {
            setMessage(
                'برای حفظ حریم خصوصی، هنگام پنهان بودن صفحه دوربین متوقف است. پس از بازگشت، آن را دوباره راه‌اندازی کنید.',
            );
            return;
        }
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            setCameraSupported(false);
            setMessage(
                'برای اسکن دوربین به اتصال امن (HTTPS یا localhost) و دسترسی رسانه نیاز است. از اسکنر USB یا Bluetooth نیز می‌توانید استفاده کنید.',
            );
            return;
        }

        const generation = cameraGenerationRef.current;
        const targetDeviceId = requestedDeviceId ?? selectedCameraId;
        try {
            const { createCameraBarcodeDecoder } =
                await import('@/lib/universal-scanner-camera');
            const decoder = await createCameraBarcodeDecoder();
            if (generation !== cameraGenerationRef.current) {
                decoder.dispose?.();
                return;
            }
            const videoConstraints: MediaTrackConstraints = {
                ...(targetDeviceId
                    ? { deviceId: { exact: targetDeviceId } }
                    : { facingMode: { ideal: 'environment' } }),
                width: { ideal: 1280 },
                height: { ideal: 720 },
            };
            const stream = await navigator.mediaDevices.getUserMedia({
                audio: false,
                video: videoConstraints,
            });
            if (generation !== cameraGenerationRef.current) {
                stream.getTracks().forEach((track) => track.stop());
                decoder.dispose?.();
                return;
            }
            streamRef.current = stream;
            decoderRef.current = decoder;
            setCameraSupported(true);

            const activeTrack = stream.getVideoTracks()[0];
            activeTrack?.addEventListener(
                'ended',
                () => {
                    if (generation !== cameraGenerationRef.current) return;
                    stopCamera();
                    setMessage(
                        'اتصال دوربین قطع شد؛ دوربین را دوباره راه‌اندازی کنید.',
                    );
                },
                { once: true },
            );
            const activeDeviceId =
                activeTrack?.getSettings().deviceId ?? targetDeviceId;
            if (activeDeviceId) setSelectedCameraId(activeDeviceId);

            const capabilities = activeTrack?.getCapabilities?.() as
                | TorchTrackCapabilities
                | undefined;
            setTorchSupported(capabilities?.torch === true);
            setTorchEnabled(false);

            if (navigator.mediaDevices.enumerateDevices) {
                const devices = await navigator.mediaDevices.enumerateDevices();
                const cameras = devices
                    .filter((device) => device.kind === 'videoinput')
                    .map((device, index) => ({
                        deviceId: device.deviceId,
                        label:
                            device.label ||
                            'دوربین ' + (index + 1).toLocaleString('fa-IR'),
                    }))
                    .filter((device) => device.deviceId !== '');
                setCameraDevices(cameras);
                if (!activeDeviceId && cameras.length) {
                    setSelectedCameraId(cameras[0].deviceId);
                }
            }

            // The dialog may close, the user may switch sources, or the
            // physical camera may be disconnected while device enumeration
            // is awaiting the browser. Do not revive a stale stream afterward.
            if (generation !== cameraGenerationRef.current) return;

            setCameraRunning(true);
            if (videoRef.current) {
                videoRef.current.srcObject = stream;
                await videoRef.current.play();
            }
            if (generation !== cameraGenerationRef.current) return;

            lastDecodeAtRef.current = 0;
            const scanFrame = async (timestamp: number) => {
                if (generation !== cameraGenerationRef.current) return;
                const video = videoRef.current;
                const decodeDue =
                    timestamp - lastDecodeAtRef.current >=
                    CAMERA_DECODE_INTERVAL_MS;
                if (
                    sessionRef.current?.status === 'running' &&
                    decodeDue &&
                    video &&
                    video.readyState >= HTMLMediaElement.HAVE_CURRENT_DATA &&
                    decoderRef.current
                ) {
                    lastDecodeAtRef.current = timestamp;
                    try {
                        const detections =
                            await decoderRef.current.detect(video);
                        if (generation !== cameraGenerationRef.current) return;
                        for (const detection of detections) {
                            const detectedFormat = detectorFormat(
                                detection.format,
                                detection.rawValue,
                            );
                            void handleValue(
                                detection.rawValue,
                                detectedFormat,
                                'camera',
                            ).catch((error: unknown) => {
                                if (generation !== cameraGenerationRef.current)
                                    return;
                                setMessage(
                                    error instanceof Error
                                        ? error.message
                                        : 'پردازش نتیجه اسکن دوربین ناموفق بود.',
                                );
                            });
                        }
                    } catch {
                        if (generation !== cameraGenerationRef.current) return;
                        setMessage(
                            'خواندن تصویر دوربین ناموفق بود. فاصله و نور محیط را تغییر دهید.',
                        );
                    }
                }
                if (generation === cameraGenerationRef.current) {
                    frameRef.current = window.requestAnimationFrame(scanFrame);
                }
            };
            frameRef.current = window.requestAnimationFrame(scanFrame);
        } catch (error) {
            if (generation !== cameraGenerationRef.current) return;
            stopCamera();
            setMessage(
                error instanceof Error
                    ? error.message
                    : 'دسترسی به دوربین برقرار نشد؛ مجوز دوربین و اتصال امن را بررسی کنید.',
            );
        }
    };

    useEffect(() => {
        if (open) {
            abortPendingResolvers();
            sessionGenerationRef.current += 1;
            sessionRef.current = new MultiScanSession({
                duplicatePolicy,
                maxEntries: 1000,
                historyLimit: 100,
                dedupeWindowMs: 850,
            });
            adapterRef.current.reset();
            recentCameraRef.current.clear();
            pendingRef.current.clear();
            setBusy(false);
            setSessionPaused(false);
            setItems([]);
            setMessage('');
            setLastScan('');
            setHidPreview('');
            setScannedCount(0);
            setCameraDevices([]);
            setSelectedCameraId('');
            setTorchSupported(false);
            setTorchEnabled(false);
            setSource('camera');
        } else {
            sessionGenerationRef.current += 1;
            abortPendingResolvers();
            stopCamera();
            setBusy(false);
            setSessionPaused(false);
        }

        return () => {
            sessionGenerationRef.current += 1;
            abortPendingResolvers();
            stopCamera();
            sessionRef.current = null;
        };
    }, [open, duplicatePolicy]);

    useEffect(() => {
        if (!open) return;

        const handleVisibilityChange = () => {
            if (document.visibilityState !== 'hidden' || !streamRef.current)
                return;
            stopCamera();
            setMessage(
                'برای حفظ حریم خصوصی، هنگام پنهان بودن صفحه دوربین متوقف شد. برای ادامه، دوربین را دوباره راه‌اندازی کنید.',
            );
        };

        document.addEventListener('visibilitychange', handleVisibilityChange);
        return () =>
            document.removeEventListener(
                'visibilitychange',
                handleVisibilityChange,
            );
    }, [open]);

    const toggleTorch = async () => {
        const track = streamRef.current?.getVideoTracks()[0];
        if (!track || !torchSupported) return;

        const generation = cameraGenerationRef.current;
        const nextEnabled = !torchEnabled;
        try {
            await track.applyConstraints({
                advanced: [
                    {
                        torch: nextEnabled,
                    } as unknown as MediaTrackConstraintSet,
                ],
            });
            if (
                generation !== cameraGenerationRef.current ||
                streamRef.current?.getVideoTracks()[0] !== track
            )
                return;
            setTorchEnabled(nextEnabled);
        } catch {
            if (
                generation !== cameraGenerationRef.current ||
                streamRef.current?.getVideoTracks()[0] !== track
            )
                return;
            setTorchSupported(false);
            setTorchEnabled(false);
            setMessage('کنترل فلاش در این دوربین قابل اعمال نیست.');
        }
    };

    useEffect(() => {
        adapterRef.current.reset();
        setHidPreview('');

        if (open && source === 'hid') {
            const handle = window.requestAnimationFrame(() => {
                document.getElementById('universal-scanner-hid-input')?.focus();
            });
            return () => window.cancelAnimationFrame(handle);
        }
    }, [open, source]);

    const onHidKeyDown = (event: KeyboardEvent<HTMLInputElement>) => {
        if (sessionRef.current?.status !== 'running') {
            event.preventDefault();
            adapterRef.current.reset();
            setHidPreview('');
            return;
        }
        const result = adapterRef.current.push(event.key, Date.now(), event);
        if (!result.handled) return;
        event.preventDefault();
        setHidPreview(result.buffer);
        if (result.scan) {
            setHidPreview('');
            void handleValue(result.scan, null, 'hid');
        }
    };

    const updateQuantityDraft = (item: ScanQueueItem, quantity: string) => {
        setQuantityDrafts((current) => ({ ...current, [item.id]: quantity }));
    };

    const commitQuantity = (item: ScanQueueItem) => {
        const draft = quantityDrafts[item.id];
        if (draft === undefined) return true;
        if (
            !/^\d+(?:\.\d{1,4})?$/u.test(draft) ||
            !Number.isFinite(Number(draft)) ||
            Number(draft) <= 0
        ) {
            setQuantityDrafts((current) => {
                const next = { ...current };
                delete next[item.id];
                return next;
            });
            syncSession();
            setMessage('تعداد باید عددی مثبت و حداکثر با چهار رقم اعشار باشد.');
            return false;
        }
        try {
            sessionRef.current?.setQuantity(item.id, draft);
            setQuantityDrafts((current) => {
                const next = { ...current };
                delete next[item.id];
                return next;
            });
            syncSession();
            setMessage('');
            return true;
        } catch (error) {
            setMessage(
                error instanceof Error
                    ? error.message
                    : 'مقدار واردشده معتبر نیست.',
            );
            return false;
        }
    };

    const removeItem = (item: ScanQueueItem) => {
        sessionRef.current?.remove(item.id);
        syncSession();
    };

    const pauseSession = () => {
        const session = sessionRef.current;
        if (!session || !session.pause()) return;

        // Fence in-flight resolver responses before aborting them so a late
        // response cannot add a row after the operator has paused scanning.
        sessionGenerationRef.current += 1;
        abortPendingResolvers();
        setBusy(false);
        adapterRef.current.reset();
        setHidPreview('');
        setSessionPaused(true);

        if (source === 'camera') stopCamera();
        setMessage(
            'اسکن موقتاً متوقف شد. برای ادامه، دکمه ادامه اسکن را بزنید.',
        );
    };

    const resumeSession = () => {
        const session = sessionRef.current;
        if (!session || !session.resume()) return;

        setSessionPaused(false);
        setMessage('');
        if (source === 'camera') {
            void startCamera();
        } else {
            window.requestAnimationFrame(() => {
                document.getElementById('universal-scanner-hid-input')?.focus();
            });
        }
    };

    const undo = () => {
        if (sessionRef.current?.undo()) {
            syncSession();
            setMessage('آخرین تغییر صف اسکن بازگردانی شد.');
        }
    };

    const apply = () => {
        for (const item of items) {
            if (!commitQuantity(item)) return;
        }
        stopCamera();
        const completed = sessionRef.current?.complete() ?? [];
        onApply(completed as ScanQueueItem[]);
        onOpenChange(false);
    };

    const cancel = () => {
        stopCamera();
        sessionRef.current?.cancel();
        onOpenChange(false);
    };

    const knownItems = items.filter((item) => item.status === 'matched');
    const unknownItems = items.filter((item) => item.status !== 'matched');
    const totalQuantity =
        sumDecimalAmounts(items.map((item) => item.quantity)) ?? '0.0000';

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) cancel();
                else onOpenChange(true);
            }}
        >
            <DialogContent className="max-h-[90vh] max-w-3xl overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>
                        کدها را پیوسته بخوانید، موارد تکراری را مدیریت کنید و
                        فقط پس از بازبینی به پیش‌نویس منتقل کنید. هیچ موجودی،
                        خرید یا فروشی با اسکن به‌تنهایی ثبت نمی‌شود.
                    </DialogDescription>
                </DialogHeader>

                <div
                    className="flex flex-wrap gap-2"
                    role="group"
                    aria-label="روش اسکن"
                >
                    <Button
                        type="button"
                        variant={source === 'camera' ? 'default' : 'outline'}
                        aria-pressed={source === 'camera'}
                        onClick={() => {
                            stopCamera();
                            setSource('camera');
                        }}
                    >
                        دوربین
                    </Button>
                    <Button
                        type="button"
                        variant={source === 'hid' ? 'default' : 'outline'}
                        aria-pressed={source === 'hid'}
                        onClick={() => {
                            stopCamera();
                            setSource('hid');
                        }}
                    >
                        اسکنر USB / Bluetooth
                    </Button>
                </div>

                {source === 'camera' ? (
                    <div className="space-y-3">
                        <div className="relative overflow-hidden rounded-xl border bg-black">
                            <video
                                ref={videoRef}
                                aria-label="پیش‌نمایش دوربین اسکن بارکد"
                                autoPlay
                                muted
                                playsInline
                                className="aspect-video max-h-[360px] w-full object-contain"
                            />
                            {!cameraRunning ? (
                                <div className="absolute inset-0 flex items-center justify-center bg-black/70 p-6 text-center text-sm text-white">
                                    دوربین تا زمان شروع اسکن فعال نمی‌شود.
                                </div>
                            ) : null}
                        </div>
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-2">
                                {cameraDevices.length > 1 ? (
                                    <label className="grid gap-1 text-xs">
                                        <span>انتخاب دوربین</span>
                                        <select
                                            aria-label="انتخاب دوربین اسکن"
                                            value={selectedCameraId}
                                            onChange={(event) => {
                                                const nextDeviceId =
                                                    event.target.value;
                                                setSelectedCameraId(
                                                    nextDeviceId,
                                                );
                                                if (cameraRunning)
                                                    void startCamera(
                                                        nextDeviceId,
                                                    );
                                            }}
                                            disabled={!cameraRunning}
                                            className="h-10 min-w-48 rounded-lg border border-input bg-background px-3 text-sm"
                                        >
                                            {cameraDevices.map((device) => (
                                                <option
                                                    key={device.deviceId}
                                                    value={device.deviceId}
                                                >
                                                    {device.label}
                                                </option>
                                            ))}
                                        </select>
                                    </label>
                                ) : null}
                                {cameraRunning && torchSupported ? (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant={
                                            torchEnabled ? 'default' : 'outline'
                                        }
                                        aria-pressed={torchEnabled}
                                        onClick={() => void toggleTorch()}
                                    >
                                        {torchEnabled
                                            ? 'خاموش‌کردن فلاش'
                                            : 'روشن‌کردن فلاش'}
                                    </Button>
                                ) : null}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                دوربین پشت دستگاه در اولویت است. دسترسی دوربین
                                فقط هنگام اسکن باز می‌ماند.
                            </p>
                            {cameraRunning ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={stopCamera}
                                >
                                    توقف دوربین
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    onClick={() => void startCamera()}
                                    disabled={sessionPaused}
                                >
                                    شروع اسکن دوربین
                                </Button>
                            )}
                        </div>
                        {!cameraSupported ? (
                            <p
                                role="status"
                                className="rounded-lg border border-dashed p-3 text-xs text-muted-foreground"
                            >
                                این مرورگر یا اتصال فعلی به دسترسی دوربین
                                نیازمند HTTPS یا localhost دسترسی ندارد. ورودی
                                USB یا Bluetooth همچنان قابل استفاده است.
                            </p>
                        ) : null}
                    </div>
                ) : (
                    <div className="space-y-2 rounded-xl border p-3">
                        <label
                            htmlFor="universal-scanner-hid-input"
                            className="text-sm font-medium"
                        >
                            کادر دریافت اسکنر صفحه‌کلیدی
                        </label>
                        <Input
                            id="universal-scanner-hid-input"
                            value={hidPreview}
                            onPaste={(event) => {
                                event.preventDefault();
                                adapterRef.current.reset();
                                setHidPreview('');
                                setMessage(
                                    'ورودی چسبانده‌شده پذیرفته نیست؛ از اسکنر صفحه‌کلیدی استفاده کنید.',
                                );
                            }}
                            onBlur={() => {
                                adapterRef.current.reset();
                                setHidPreview('');
                            }}
                            onKeyDown={onHidKeyDown}
                            autoComplete="off"
                            autoCapitalize="off"
                            spellCheck={false}
                            placeholder="اسکنر را وصل کنید و کادر را در حالت فوکوس نگه دارید..."
                            aria-describedby="universal-scanner-hid-help"
                            dir="ltr"
                            className="text-left font-mono"
                        />
                        <p
                            id="universal-scanner-hid-help"
                            className="text-xs leading-5 text-muted-foreground"
                        >
                            این کادر فقط ورودی همین اسکنر را می‌خواند. پایان‌دهنده
                            Enter یا Tab برای دستگاه مناسب است؛ تایپ سایر فرم‌ها
                            دریافت نمی‌شود.
                        </p>
                    </div>
                )}

                {message ? (
                    <p
                        role="status"
                        aria-live="polite"
                        className="rounded-lg border bg-muted/40 p-3 text-sm"
                    >
                        {message}
                    </p>
                ) : null}

                <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-muted/40 p-3">
                    <div className="flex flex-wrap gap-2">
                        <Badge variant="secondary">
                            {scannedCount.toLocaleString('fa-IR')} اسکن
                            پذیرفته‌شده
                        </Badge>
                        <Badge variant="outline">
                            {knownItems.length.toLocaleString('fa-IR')}{' '}
                            {entityLabel} شناسایی‌شده
                        </Badge>
                        {unknownItems.length ? (
                            <Badge variant="destructive">
                                {unknownItems.length.toLocaleString('fa-IR')}{' '}
                                مورد نیازمند بررسی
                            </Badge>
                        ) : null}
                        {sessionPaused ? (
                            <Badge variant="outline">
                                اسکن موقتاً متوقف است
                            </Badge>
                        ) : null}
                    </div>
                    <span className="text-xs text-muted-foreground tabular-nums">
                        {quantityEnabled ? 'مجموع تعداد: ' : 'تعداد موارد: '}
                        {quantityEnabled
                            ? formatDecimalAmount(totalQuantity)
                            : items.length.toLocaleString('fa-IR')}
                    </span>
                </div>

                {lastScan ? (
                    <p className="text-xs text-muted-foreground" dir="ltr">
                        آخرین شناسه: {lastScan}
                    </p>
                ) : null}

                <div
                    className="max-h-64 space-y-2 overflow-y-auto"
                    role="list"
                    aria-label="صف اسکن"
                    tabIndex={0}
                >
                    {items.length ? (
                        items.map((item) => (
                            <div
                                key={item.id}
                                role="listitem"
                                className={
                                    'grid gap-2 rounded-lg border p-3 sm:items-center ' +
                                    (quantityEnabled
                                        ? 'sm:grid-cols-[minmax(0,1fr)_110px_auto]'
                                        : 'sm:grid-cols-[minmax(0,1fr)_auto]')
                                }
                            >
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <strong className="text-sm">
                                            {item.name ??
                                                entityLabel + ' ناشناخته'}
                                        </strong>
                                        <Badge
                                            variant={
                                                item.status === 'matched'
                                                    ? 'secondary'
                                                    : 'destructive'
                                            }
                                        >
                                            {item.status === 'matched'
                                                ? 'شناسایی شد'
                                                : item.status === 'unknown'
                                                  ? 'ثبت نشده'
                                                  : 'خطا'}
                                        </Badge>
                                    </div>
                                    <p
                                        className="text-xs text-muted-foreground"
                                        dir="ltr"
                                    >
                                        {(item.sku ? item.sku + ' · ' : '') +
                                            item.barcode}
                                    </p>
                                    {item.gs1 ? (
                                        <div className="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                            {item.gs1['01'] ||
                                            item.gs1['02'] ? (
                                                <span dir="ltr">
                                                    GTIN:{' '}
                                                    {item.gs1['01'] ??
                                                        item.gs1['02']}
                                                </span>
                                            ) : null}
                                            {item.gs1['10'] ? (
                                                <span>
                                                    بچ:{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['10']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['11'] ? (
                                                <span>
                                                    تولید (YYMMDD):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['11']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['13'] ? (
                                                <span>
                                                    بسته‌بندی (YYMMDD):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['13']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['15'] ? (
                                                <span>
                                                    بهترین زمان مصرف (YYMMDD):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['15']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['16'] ? (
                                                <span>
                                                    فروش تا (YYMMDD):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['16']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['17'] ? (
                                                <span>
                                                    انقضا (YYMMDD):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['17']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7003'] ? (
                                                <span>
                                                    زمان انقضا (YYMMDDhhmm):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7003']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7004'] !== undefined ? (
                                                <span>
                                                    توان فعال (AI 7004):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7004']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7005'] ? (
                                                <span>
                                                    منطقه صید (AI 7005):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7005']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7006'] ? (
                                                <span>
                                                    تاریخ نخستین انجماد
                                                    (YYMMDD):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7006']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7007'] ? (
                                                <span>
                                                    تاریخ برداشت
                                                    (YYMMDD[YYMMDD]):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7007']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7008'] ? (
                                                <span>
                                                    گونه آبزی (AI 7008):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7008']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7009'] ? (
                                                <span>
                                                    نوع ابزار صید (AI 7009):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7009']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7010'] ? (
                                                <span>
                                                    روش تولید (AI 7010):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7010']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7011'] ? (
                                                <span>
                                                    مهلت آزمون (YYMMDD[hhmm]):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7011']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7020'] ? (
                                                <span>
                                                    بچ بازسازی (AI 7020):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7020']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7021'] ? (
                                                <span>
                                                    وضعیت عملکرد (AI 7021):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7021']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['7022'] ? (
                                                <span>
                                                    وضعیت بازنگری (AI 7022):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['7022']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['21'] ? (
                                                <span>
                                                    سریال:{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['21']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['30'] ? (
                                                <span>
                                                    تعداد بسته (AI 30):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['30']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['37'] ? (
                                                <span>
                                                    تعداد اقلام (AI 37):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['37']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['3103'] ? (
                                                <span>
                                                    وزن خالص (AI 3103):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['3103']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8002'] ? (
                                                <span>
                                                    شناسه تلفن همراه (AI 8002):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8002']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8003'] ? (
                                                <span>
                                                    دارایی بازگشت‌پذیر GRAI (AI
                                                    8003):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8003']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8004'] ? (
                                                <span>
                                                    شناسه دارایی GIAI (AI 8004):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8004']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8006'] ? (
                                                <span>
                                                    شناسه قطعه ITIP (AI 8006):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8006']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8001'] ? (
                                                <span>
                                                    ابعاد رول محصول (AI 8001):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8001']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8005'] ? (
                                                <span>
                                                    قیمت به‌ازای واحد (AI 8005):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8005']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8008'] ? (
                                                <span>
                                                    زمان تولید (YYMMDDhhmmss):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8008']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8010'] ? (
                                                <span>
                                                    شناسه قطعه (CPID):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8010']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8011'] ? (
                                                <span>
                                                    سریال قطعه (CPID):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8011']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8012'] ? (
                                                <span>
                                                    نسخه نرم‌افزار (AI 8012):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8012']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8013'] ? (
                                                <span>
                                                    شماره مدل جهانی (GMN):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8013']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8017'] ? (
                                                <span>
                                                    شناسه خدمت ارائه‌دهنده GSRN:{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8017']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8018'] ? (
                                                <span>
                                                    شناسه خدمت دریافت‌کننده GSRN:{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8018']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8019'] ? (
                                                <span>
                                                    شناسه نمونه خدمت (AI 8019):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8019']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8026'] ? (
                                                <span>
                                                    محتوای قطعات ITIP (AI 8026):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8026']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {item.gs1['8030'] ? (
                                                <span>
                                                    امضای دیجیتال GS1 (AI 8030،
                                                    بدون اعتبارسنجی رمزنگارانه):{' '}
                                                    <bdi dir="ltr">
                                                        {item.gs1['8030']}
                                                    </bdi>
                                                </span>
                                            ) : null}
                                            {Object.entries(item.gs1)
                                                .filter(([ai]) =>
                                                    isGs1InternalAi(ai),
                                                )
                                                .map(([ai, data]) => (
                                                    <span key={ai}>
                                                        فیلد داخلی سازمانی GS1
                                                        (AI {ai}):{' '}
                                                        <bdi dir="ltr">
                                                            {data || 'خالی'}
                                                        </bdi>
                                                    </span>
                                                ))}
                                            {Object.keys(item.gs1).some(
                                                isGs1InternalAi,
                                            ) ? (
                                                <span className="basis-full text-muted-foreground">
                                                    فیلدهای اختصاصی ۹۰ تا ۹۹ فقط
                                                    در صف محلی نگه داشته می‌شوند
                                                    و برای شناسایی سرور ارسال
                                                    نمی‌شوند.
                                                </span>
                                            ) : null}

                                            {item.serialized ? (
                                                <span>
                                                    مقدار این ردیف به‌دلیل شناسه
                                                    سریالی روی ۱ ثابت است.
                                                </span>
                                            ) : null}
                                        </div>
                                    ) : null}
                                    {item.error ? (
                                        <p className="text-xs text-destructive">
                                            {item.error}
                                        </p>
                                    ) : null}
                                </div>
                                {quantityEnabled ? (
                                    <Input
                                        aria-label={
                                            'تعداد ' +
                                            (item.name ?? item.barcode)
                                        }
                                        type="number"
                                        min="0.0001"
                                        step="0.0001"
                                        value={
                                            quantityDrafts[item.id] ??
                                            item.quantity
                                        }
                                        onChange={(event) =>
                                            updateQuantityDraft(
                                                item,
                                                event.target.value,
                                            )
                                        }
                                        onBlur={() => commitQuantity(item)}
                                        disabled={
                                            item.status !== 'matched' ||
                                            item.serialized
                                        }
                                        className="text-left tabular-nums"
                                    />
                                ) : null}
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    onClick={() => removeItem(item)}
                                    aria-label={
                                        'حذف ' +
                                        (item.name ??
                                            entityLabel + ' ' + item.barcode) +
                                        ' از صف'
                                    }
                                >
                                    حذف
                                </Button>
                            </div>
                        ))
                    ) : (
                        <div
                            role="listitem"
                            className="rounded-xl border border-dashed p-8 text-center text-sm text-muted-foreground"
                        >
                            هنوز موردی اسکن نشده است.
                        </div>
                    )}
                </div>

                <DialogFooter className="flex-wrap sm:justify-between">
                    <div className="flex flex-wrap gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={
                                sessionPaused ? resumeSession : pauseSession
                            }
                        >
                            {sessionPaused ? 'ادامه اسکن' : 'توقف موقت'}
                        </Button>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={undo}
                            disabled={!items.length}
                        >
                            بازگردانی
                        </Button>
                        <Button type="button" variant="ghost" onClick={cancel}>
                            لغو و پاک‌کردن صف
                        </Button>
                    </div>
                    <Button
                        type="button"
                        onClick={apply}
                        disabled={!items.length || busy}
                    >
                        انتقال صف به فرم
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
