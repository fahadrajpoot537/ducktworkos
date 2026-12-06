<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ tabs: Array<{ id: string; label: string; href: string }>; current: string }>();
</script>

<template>
    <div class="flex gap-6 border-b border-transparent">
        <Link
            v-for="tab in tabs"
            :key="tab.id"
            :href="tab.href"
            prefetch
            class="border-b-2 px-0.5 pb-2 text-sm font-semibold"
            :class="tab.id === current ? 'border-[#FCCA14] text-[#0b1b4a]' : 'border-transparent text-slate-500'"
        >
            {{ tab.label }}
        </Link>
    </div>
</template>
