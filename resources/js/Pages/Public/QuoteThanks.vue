<script lang="ts">
import AuthLayout from '@/Layouts/AuthLayout.vue';

export default { layout: AuthLayout };
</script>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineProps<{ decision: string }>();
</script>

<template>
    <Head title="Quote response" />
    <h1 class="text-2xl font-semibold text-ink">Thank you</h1>
    <p class="mt-2 text-slate">Your response was recorded.</p>
</template>
