import readerWasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url';

export type CameraBarcodeDetection = {
    rawValue: string;
    format: string;
};

export type CameraBarcodeDecoder = {
    detect: (video: HTMLVideoElement) => Promise<CameraBarcodeDetection[]>;
    dispose: () => void;
};

const formats = [
    'EAN13',
    'EAN8',
    'UPCA',
    'UPCE',
    'Code128',
    'Code39',
    'Code93',
    'ITF',
    'ITF14',
    'DataBar',
    'DataBarExp',
    'DataBarLtd',
    'QRCode',
    'MicroQRCode',
    'DataMatrix',
    'PDF417',
    'Aztec',
] as const;

let runtimePromise: Promise<typeof import('zxing-wasm/reader')> | null = null;

async function loadReaderRuntime(): Promise<
    typeof import('zxing-wasm/reader')
> {
    if (!runtimePromise) {
        runtimePromise = import('zxing-wasm/reader')
            .then(async (runtime) => {
                await runtime.prepareZXingModule({
                    overrides: {
                        locateFile: (path, prefix) =>
                            path.endsWith('.wasm')
                                ? readerWasmUrl
                                : prefix + path,
                    },
                    fireImmediately: true,
                });
                return runtime;
            })
            .catch((error: unknown) => {
                runtimePromise = null;
                throw error;
            });
    }
    return runtimePromise;
}

/**
 * Reader-only ZXing-C++ WebAssembly decoder. The WASM URL is emitted by Vite
 * into Lenya's own build assets; no image or barcode data is sent to a CDN.
 */
export async function createCameraBarcodeDecoder(): Promise<CameraBarcodeDecoder> {
    const runtime = await loadReaderRuntime();
    const canvas = document.createElement('canvas');
    const context = canvas.getContext('2d', { willReadFrequently: true });
    if (!context)
        throw new Error('مرورگر امکان آماده‌سازی فریم دوربین را ندارد.');

    let lastDecodeAt = 0;
    let disposed = false;

    return {
        async detect(
            video: HTMLVideoElement,
        ): Promise<CameraBarcodeDetection[]> {
            if (disposed || video.videoWidth < 1 || video.videoHeight < 1)
                return [];
            const now = performance.now();
            if (now - lastDecodeAt < 180) return [];
            lastDecodeAt = now;

            const scale = Math.min(
                1,
                1280 / Math.max(video.videoWidth, video.videoHeight),
            );
            const width = Math.max(1, Math.round(video.videoWidth * scale));
            const height = Math.max(1, Math.round(video.videoHeight * scale));
            if (canvas.width !== width || canvas.height !== height) {
                canvas.width = width;
                canvas.height = height;
            }
            context.drawImage(video, 0, 0, width, height);
            const frame = context.getImageData(0, 0, width, height);
            const decoded = await runtime.readBarcodes(frame, {
                formats: [...formats],
                tryHarder: true,
                tryRotate: true,
                tryInvert: true,
                tryDownscale: true,
                maxNumberOfSymbols: 12,
                returnErrors: false,
                validateOptionalChecksum: true,
            });

            return decoded
                .filter(
                    (result) =>
                        typeof result.text === 'string' &&
                        result.text.length > 0 &&
                        !result.error,
                )
                .map((result) => ({
                    rawValue: result.text,
                    format: String(result.format),
                }));
        },
        dispose() {
            disposed = true;
            canvas.width = 0;
            canvas.height = 0;
        },
    };
}
