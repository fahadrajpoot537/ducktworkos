<script setup lang="ts">
import { onMounted, ref } from 'vue';

const canvas = ref<HTMLCanvasElement | null>(null);
let drawing = false;

function context(): CanvasRenderingContext2D | null {
    return canvas.value?.getContext('2d') ?? null;
}

function position(event: PointerEvent): { x: number; y: number } | null {
    const pad = canvas.value;

    if (!pad) {
        return null;
    }

    const bounds = pad.getBoundingClientRect();

    return {
        x: (event.clientX - bounds.left) * (pad.width / bounds.width),
        y: (event.clientY - bounds.top) * (pad.height / bounds.height),
    };
}

function start(event: PointerEvent): void {
    const point = position(event);
    const ctx = context();

    if (!point || !ctx) {
        return;
    }

    drawing = true;
    ctx.beginPath();
    ctx.moveTo(point.x, point.y);
    canvas.value?.setPointerCapture(event.pointerId);
}

function move(event: PointerEvent): void {
    if (!drawing) {
        return;
    }

    const point = position(event);
    const ctx = context();

    if (!point || !ctx) {
        return;
    }

    ctx.lineTo(point.x, point.y);
    ctx.stroke();
}

function end(): void {
    drawing = false;
}

function clear(): void {
    const pad = canvas.value;
    const ctx = context();

    if (!pad || !ctx) {
        return;
    }

    ctx.clearRect(0, 0, pad.width, pad.height);
}

function toPng(): Promise<Blob | null> {
    return new Promise((resolve) => {
        canvas.value?.toBlob((blob) => resolve(blob), 'image/png');
    });
}

onMounted(() => {
    const ctx = context();

    if (!ctx) {
        return;
    }

    ctx.strokeStyle = '#0b1b4a';
    ctx.lineWidth = 2;
    ctx.lineCap = 'round';
});

defineExpose({ clear, toPng });
</script>

<template>
    <div>
        <canvas
            ref="canvas"
            width="480"
            height="160"
            class="w-full touch-none rounded-lg bg-white ring-1 ring-line"
            aria-label="Signature"
            @pointerdown="start"
            @pointermove="move"
            @pointerup="end"
            @pointerleave="end"
        />
        <button type="button" class="mt-2 text-sm font-semibold text-brand" @click="clear">Clear signature</button>
    </div>
</template>
