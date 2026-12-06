<script setup lang="ts">
import { Chart } from 'chart.js/auto';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{ rows: Array<{ day: string; total: number }> }>();
const canvas = ref<HTMLCanvasElement | null>(null);
let chart: Chart | null = null;

function label(day: string): string {
    return new Date(`${day}T00:00:00`).toLocaleDateString('en', { month: 'short', day: 'numeric' });
}

function draw(): void {
    if (!canvas.value) {
        return;
    }

    const styles = getComputedStyle(document.documentElement);
    const navy = styles.getPropertyValue('--color-brand').trim() || '#011441';
    const yellow = styles.getPropertyValue('--color-accent').trim() || '#fec506';
    const muted = styles.getPropertyValue('--color-muted').trim() || '#3f4a63';
    const line = styles.getPropertyValue('--color-line').trim() || '#e4e7ee';
    const peak = props.rows.reduce((highest, row) => Math.max(highest, row.total), 0);
    let marked = -1;

    for (let index = props.rows.length - 1; index >= 0; index -= 1) {
        if ((props.rows[index]?.total ?? 0) > 0) {
            marked = index;
            break;
        }
    }

    chart?.destroy();
    chart = new Chart(canvas.value, {
        type: 'line',
        data: {
            labels: props.rows.map((row) => label(row.day)),
            datasets: [{
                label: 'Companies',
                data: props.rows.map((row) => row.total),
                fill: true,
                backgroundColor: 'rgba(1, 20, 65, 0.08)',
                borderColor: navy,
                borderWidth: 2,
                tension: 0.35,
                pointRadius: props.rows.map((row, index) => (index === marked ? 6 : (row.total > 0 ? 4 : 0))),
                pointHoverRadius: 7,
                pointBackgroundColor: props.rows.map((_, index) => (index === marked ? yellow : navy)),
                pointBorderColor: navy,
                pointBorderWidth: 2,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: { duration: 280 },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: navy,
                    titleColor: '#ffffff',
                    bodyColor: '#ffffff',
                    padding: 10,
                    cornerRadius: 8,
                    displayColors: false,
                    callbacks: {
                        label(item): string {
                            const total = item.parsed.y ?? 0;

                            return `${total} ${total === 1 ? 'company' : 'companies'}`;
                        },
                    },
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { display: false },
                    ticks: {
                        color: muted,
                        maxRotation: 0,
                        autoSkip: true,
                        maxTicksLimit: 6,
                        font: { size: 11 },
                    },
                },
                y: {
                    beginAtZero: true,
                    suggestedMax: Math.max(4, peak),
                    border: { display: false },
                    grid: { color: line },
                    ticks: {
                        color: muted,
                        precision: 0,
                        maxTicksLimit: 5,
                        font: { size: 11 },
                    },
                },
            },
        },
    });
}

onMounted(draw);

watch(() => props.rows, draw);

onBeforeUnmount(() => {
    chart?.destroy();
    chart = null;
});
</script>

<template>
    <div class="relative mt-6 h-56">
        <canvas ref="canvas" aria-label="New companies over the last 30 days" />
    </div>
</template>
