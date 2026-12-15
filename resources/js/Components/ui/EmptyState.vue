<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Button from '@/Components/ui/Button.vue';

defineProps<{
    title: string;
    href?: string;
    action?: string;
}>();
</script>

<template>
    <div class="rounded-xl bg-white px-4 py-10 text-center shadow-sm ring-1 ring-line">
        <p class="text-sm text-muted">{{ title }}</p>
        <Link v-if="href && action" :href="href" class="mt-4 inline-flex">
            <Button>{{ action }}</Button>
        </Link>
    </div>
</template>
