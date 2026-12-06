<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
</script>

<template>
    <Head title="Welcome" />

    <div class="grid min-h-screen lg:grid-cols-2">
        <section class="brand-panel flex flex-col justify-between px-8 py-10 text-white sm:px-14 lg:py-14" aria-label="Ductworkos">
            <div>
                <img
                    src="/logo.png"
                    alt="Ductworkos"
                    width="271"
                    height="175"
                    class="h-24 w-auto mix-blend-lighten sm:h-28"
                >
                <p class="mt-8 max-w-md text-3xl leading-tight font-semibold sm:text-4xl">
                    Margin control for HVAC companies.
                </p>
            </div>
            <p class="mt-16 max-w-sm text-sm leading-6 text-white/80">
                Customers, properties, and equipment in one company workspace. Built for owners, dispatchers, technicians, and accountants.
            </p>
        </section>

        <main class="flex items-center bg-canvas px-6 py-12 sm:px-12">
            <div class="mx-auto w-full max-w-lg">
                <p class="text-sm font-semibold tracking-wide text-brand uppercase">HVAC operations</p>
                <h1 class="mt-3 text-4xl font-semibold tracking-tight text-ink">Know the margin on every unit.</h1>
                <p class="mt-4 text-base leading-7 text-muted">
                    Ductworkos keeps each company's customers, locations, and equipment isolated, with roles that match how a shop actually runs.
                </p>
                <div class="mt-8 flex flex-wrap gap-3">
                    <Link href="/login" prefetch class="inline-flex rounded-lg bg-brand px-4 py-2 text-sm font-semibold text-white">Sign in</Link>
                    <Link href="/register" prefetch class="inline-flex rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-brand">Create a company</Link>
                </div>
                <span class="mt-8 block h-1 w-16 rounded-full bg-accent" aria-hidden="true"></span>
                <dl class="mt-10 grid gap-4 sm:grid-cols-3">
                    <div class="rounded-xl bg-surface p-4 shadow-sm ring-1 ring-line">
                        <dt class="text-xs font-medium tracking-wide text-muted uppercase">Workspace</dt>
                        <dd class="mt-2 text-sm font-semibold text-ink">Per company</dd>
                    </div>
                    <div class="rounded-xl bg-surface p-4 shadow-sm ring-1 ring-line">
                        <dt class="text-xs font-medium tracking-wide text-muted uppercase">Records</dt>
                        <dd class="mt-2 text-sm font-semibold text-ink">Asset first</dd>
                    </div>
                    <div class="rounded-xl bg-surface p-4 shadow-sm ring-1 ring-line">
                        <dt class="text-xs font-medium tracking-wide text-muted uppercase">Access</dt>
                        <dd class="mt-2 text-sm font-semibold text-ink">Role based</dd>
                    </div>
                </dl>
            </div>
        </main>
    </div>
</template>
