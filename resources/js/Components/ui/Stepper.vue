<script setup lang="ts">
defineProps<{
    steps: string[];
    current: number;
}>();
</script>

<template>
    <ol class="flex flex-wrap gap-2" aria-label="Progress">
        <li
            v-for="(step, index) in steps"
            :key="step"
            class="rounded-full px-3 py-1 text-xs font-semibold"
            :class="index === current ? 'bg-brand text-white' : index < current ? 'bg-accent text-brand' : 'bg-white text-muted ring-1 ring-line'"
            :aria-current="index === current ? 'step' : undefined"
        >
            {{ index + 1 }}. {{ step }}
        </li>
    </ol>
</template>
