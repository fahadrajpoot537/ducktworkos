<script setup lang="ts">
import { applyFavicon } from '@/favicon';
import { usePage } from '@inertiajs/vue3';
import { watch } from 'vue';

const page = usePage();

watch(() => page.props.branding, (branding) => {
    applyFavicon(branding.favicon_url);
}, { immediate: true });
</script>

<template>
    <div class="grid min-h-screen lg:grid-cols-2">
        <aside class="relative hidden flex-col justify-between overflow-hidden bg-brand p-12 text-white lg:flex">
            <img src="/logo.png" alt="Ductworkos" width="271" height="175" class="relative z-10 mix-blend-lighten">
            <div class="relative z-10">
                <p class="max-w-md text-3xl font-semibold tracking-tight">Know the margin on every unit.</p>
                <p class="mt-4 max-w-md text-sm leading-6 text-white/75">
                    Customers, locations, and equipment for HVAC companies that want a clear picture of the work.
                </p>
            </div>
            <p class="relative z-10 text-xs text-white/60">Ductworkos</p>
            <div
                class="pointer-events-none absolute inset-0 opacity-30"
                style="background-image: radial-gradient(circle, var(--color-accent) 1px, transparent 1px); background-size: 22px 22px;"
            />
        </aside>
        <main class="flex items-center justify-center bg-canvas px-6 py-12">
            <div class="w-full max-w-md">
                <div class="mb-8 h-[58px] w-fit overflow-hidden rounded-lg bg-brand lg:hidden">
                    <img src="/logo.png" alt="Ductworkos" width="271" height="175" class="-mt-[47px] h-[161px] w-auto max-w-none mix-blend-lighten">
                </div>
                <slot />
            </div>
        </main>
    </div>
</template>
