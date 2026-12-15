<script setup lang="ts">
defineEmits<{ submit: [] }>();
</script>

<template>
    <form class="mt-6 mb-16 grid gap-3 rounded-2xl bg-white p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-4" @submit.prevent="$emit('submit')">
        <slot />
    </form>
</template>
