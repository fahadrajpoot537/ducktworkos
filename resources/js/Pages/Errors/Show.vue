<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    status: number;
    billing_href?: string | null;
    reference?: string | null;
    message?: string | null;
}>();

function refresh(): void {
    window.location.reload();
}

const home = computed(() => {
    const user = usePage().props.auth?.user;

    if (!user) {
        return '/';
    }

    return user.is_super_admin && !user.company_ulid ? '/admin' : '/app';
});

const copy = computed(() => {
    const messages: Record<number, { title: string; body: string }> = {
        403: {
            title: 'You cannot open this page',
            body: 'Your account does not have access to this part of Ductworkos.',
        },
        404: {
            title: 'That page is not here',
            body: 'The link may be out of date, or the record is not in this company.',
        },
        419: {
            title: 'Your session expired',
            body: 'Your session expired. Please refresh and try again.',
        },
        429: {
            title: 'Too many requests',
            body: 'Too many requests. Wait a moment and try again.',
        },
        500: {
            title: 'Something went wrong',
            body: 'The request did not finish. Try again in a moment.',
        },
        503: {
            title: 'Ductworkos is briefly unavailable',
            body: 'We are updating the platform. Please try again shortly.',
        },
    };

    return (
        messages[props.status] ?? {
            title: 'Request could not be completed',
            body: 'Go back to the home page and try again.',
        }
    );
});
</script>

<template>
    <Head :title="copy.title" />

    <main class="flex items-center px-2 py-10">
        <div class="mx-auto w-full max-w-lg overflow-hidden rounded-xl bg-surface shadow-sm ring-1 ring-line">
            <div class="bg-brand px-8 py-5">
                <img
                    src="/logo.png"
                    alt="Ductworkos"
                    width="271"
                    height="175"
                    class="h-16 w-auto mix-blend-lighten"
                >
            </div>
            <div class="p-8">
                <p class="text-sm font-semibold tracking-wide text-accent-700 uppercase">{{ status }}</p>
                <h1 class="mt-3 text-3xl font-semibold tracking-tight text-ink">{{ copy.title }}</h1>
                <p class="mt-3 text-base leading-7 text-muted">{{ message || copy.body }}</p>
                <p v-if="reference" class="mt-3 text-sm text-muted">Reference: {{ reference }}</p>
            <button
                v-if="status === 419"
                type="button"
                class="mt-8 inline-flex items-center rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-brand"
                @click="refresh"
            >
                Refresh and continue
            </button>
            <div v-else class="mt-8 flex flex-wrap gap-3">
                <Link
                    v-if="billing_href"
                    :href="billing_href"
                    class="inline-flex items-center rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-brand"
                >
                    Open billing
                </Link>
                <Link
                    :href="home"
                    class="inline-flex items-center rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white"
                >
                    Back to the dashboard
                </Link>
            </div>
            </div>
        </div>
    </main>
</template>
