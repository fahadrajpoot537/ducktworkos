<script setup lang="ts">
import { ref } from 'vue';

const open = ref(false);
</script>

<template>
    <div class="relative">
        <button type="button" class="rounded-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand" @click="open = !open">
            <slot name="trigger" />
        </button>
        <div v-if="open" class="absolute right-0 z-20 mt-2 min-w-48 rounded-xl bg-surface p-2 shadow-lg ring-1 ring-line">
            <slot />
        </div>
    </div>
</template>
