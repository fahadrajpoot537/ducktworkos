<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ items: Array<{ label: string; href?: string }> }>();
</script>

<template>
    <nav aria-label="Breadcrumb" class="text-sm text-muted">
        <ol class="flex flex-wrap items-center gap-2">
            <li v-for="(item, index) in items" :key="item.label" class="flex items-center gap-2">
                <Link v-if="item.href" :href="item.href" prefetch class="hover:text-ink">{{ item.label }}</Link>
                <span v-else class="text-ink">{{ item.label }}</span>
                <span v-if="index < items.length - 1" aria-hidden="true">/</span>
            </li>
        </ol>
    </nav>
</template>
