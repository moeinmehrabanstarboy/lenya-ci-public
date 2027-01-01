import { useRef, useState } from 'react';

export type CopiedValue = string | null;
export type CopyFn = (text: string) => Promise<boolean>;
export type UseClipboardReturn = [CopiedValue, CopyFn];

export function useClipboard(): UseClipboardReturn {
    const [copiedText, setCopiedText] = useState<CopiedValue>(null);
    const latestRequest = useRef(0);

    const copy: CopyFn = async (text) => {
        const requestId = ++latestRequest.current;
        setCopiedText(null);

        if (
            typeof navigator === 'undefined' ||
            typeof navigator.clipboard?.writeText !== 'function'
        ) {
            return false;
        }

        try {
            await navigator.clipboard.writeText(text);

            if (requestId === latestRequest.current) {
                setCopiedText(text);
            }

            return true;
        } catch {
            if (requestId === latestRequest.current) {
                setCopiedText(null);
            }

            return false;
        }
    };

    return [copiedText, copy];
}
