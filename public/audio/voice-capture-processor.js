class LenyaVoiceCaptureProcessor extends AudioWorkletProcessor {
    constructor(options) {
        super();

        const processorOptions = options.processorOptions ?? {};
        this.targetSampleRate = Math.max(
            8000,
            Math.min(48000, Number(processorOptions.targetSampleRate) || 16000),
        );
        this.frameSamples = Math.max(
            80,
            Math.min(960, Number(processorOptions.frameSamples) || 320),
        );
        this.ratio = sampleRate / this.targetSampleRate;
        this.position = 0;
        this.inputBuffer = [];
        this.frame = new Int16Array(this.frameSamples);
        this.frameOffset = 0;
    }

    process(inputs, outputs) {
        const output = outputs[0];
        if (output) {
            for (const channel of output) {
                channel.fill(0);
            }
        }

        const input = inputs[0]?.[0];
        if (!input || input.length === 0) {
            return true;
        }

        for (let index = 0; index < input.length; index += 1) {
            this.inputBuffer.push(input[index]);
        }

        while (this.position + 1 < this.inputBuffer.length) {
            const index = Math.floor(this.position);
            const fraction = this.position - index;
            const left = this.inputBuffer[index];
            const right = this.inputBuffer[index + 1];
            const sample = Math.max(
                -1,
                Math.min(1, left + (right - left) * fraction),
            );
            const integer =
                sample < 0
                    ? Math.round(sample * 32768)
                    : Math.round(sample * 32767);

            this.frame[this.frameOffset] = integer;
            this.frameOffset += 1;

            if (this.frameOffset >= this.frameSamples) {
                const buffer = this.frame.buffer;
                this.port.postMessage(buffer, [buffer]);
                this.frame = new Int16Array(this.frameSamples);
                this.frameOffset = 0;
            }

            this.position += this.ratio;
        }

        const dropCount = Math.min(
            Math.max(0, Math.floor(this.position) - 1),
            Math.max(0, this.inputBuffer.length - 1),
        );
        if (dropCount > 0) {
            this.inputBuffer = this.inputBuffer.slice(dropCount);
            this.position -= dropCount;
        }

        return true;
    }
}

registerProcessor('lenya-voice-capture', LenyaVoiceCaptureProcessor);
