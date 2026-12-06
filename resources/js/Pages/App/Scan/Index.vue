<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import FormErrors from '@/Components/ui/FormErrors.vue';
import Input from '@/Components/ui/Input.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';

const form = useForm({ code: '' });
const cameraError = ref<string | null>(null);
const video = ref<HTMLVideoElement | null>(null);
let stream: MediaStream | null = null;
let timer = 0;

type BarcodeHit = { rawValue?: string };
type BarcodeDetectorLike = { detect: (source: CanvasImageSource) => Promise<BarcodeHit[]> };

function submit(code: string): void {
    form.code = code;
    form.post('/app/scan');
}

function cameraMessage(error: unknown): string {
    const name = error instanceof DOMException ? error.name : '';

    if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') {
        return 'Camera permission was blocked. Allow the camera, or type the code.';
    }

    if (name === 'NotFoundError' || name === 'OverconstrainedError' || name === 'DevicesNotFoundError') {
        return 'No camera was found. Type the code instead.';
    }

    if (name === 'NotReadableError' || name === 'TrackStartError') {
        return 'The camera is in use by another app. Close it, or type the code.';
    }

    return 'The camera could not be opened. Type the code instead.';
}

async function openCamera(): Promise<MediaStream> {
    const attempts: MediaStreamConstraints[] = [
        { video: { facingMode: { ideal: 'environment' } } },
        { video: true },
    ];
    let last: unknown = new Error('The camera could not be opened.');

    for (const constraints of attempts) {
        try {
            return await navigator.mediaDevices.getUserMedia(constraints);
        } catch (error) {
            last = error;
            const name = error instanceof DOMException ? error.name : '';

            if (name === 'NotAllowedError' || name === 'PermissionDeniedError' || name === 'SecurityError') {
                throw error;
            }
        }
    }

    throw last;
}

async function start(): Promise<void> {
    cameraError.value = null;

    if (!window.isSecureContext) {
        cameraError.value = 'Camera scanning needs a secure connection (HTTPS). You can still type the code.';

        return;
    }

    if (!navigator.mediaDevices?.getUserMedia) {
        cameraError.value = 'This browser cannot open the camera. Type the code instead.';

        return;
    }

    try {
        stream = await openCamera();
    } catch (error) {
        cameraError.value = cameraMessage(error);

        return;
    }

    if (video.value) {
        video.value.srcObject = stream;
        await video.value.play();
    }

    const Detector = (window as Window & { BarcodeDetector?: new (options: { formats: string[] }) => BarcodeDetectorLike }).BarcodeDetector;

    if (Detector) {
        const detector = new Detector({ formats: ['qr_code'] });
        timer = window.setInterval(async () => {
            if (!video.value) {
                return;
            }

            const hits = await detector.detect(video.value);
            const value = hits[0]?.rawValue;

            if (value) {
                window.clearInterval(timer);
                submit(value);
            }
        }, 400);

        return;
    }

    const { BrowserMultiFormatReader } = await import('@zxing/browser');
    const reader = new BrowserMultiFormatReader();

    if (!video.value) {
        return;
    }

    let controls: { stop: () => void } | null = null;
    controls = await reader.decodeFromVideoElement(video.value, (result) => {
        const value = result?.getText();

        if (value) {
            controls?.stop();
            submit(value);
        }
    });
}

onBeforeUnmount(() => {
    window.clearInterval(timer);
    stream?.getTracks().forEach((track) => track.stop());
});
</script>

<template>
    <Head title="Scan" />
    <h1 class="text-2xl font-semibold text-ink">Scan a unit</h1>
    <p class="mt-2 text-sm text-muted">Point the camera at a Ductworkos label, or type the code.</p>
    <p v-if="cameraError" class="mt-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ cameraError }}</p>
    <video ref="video" class="mt-4 aspect-square w-full max-w-sm rounded-xl bg-black object-cover" playsinline muted />
    <Button class="mt-4" @click="start">Start camera</Button>
    <form class="mt-6 max-w-md space-y-3" @submit.prevent="submit(form.code)">
        <FormErrors :errors="form.errors" />
        <Input id="code" v-model="form.code" label="Code or URL" :error="form.errors.code" />
        <Button type="submit" :disabled="form.processing">Look up</Button>
    </form>
</template>
