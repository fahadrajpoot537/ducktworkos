<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Badge from '@/Components/ui/Badge.vue';
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import SectionError from '@/Components/ui/SectionError.vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps<{
    buckets: Array<{ days: number; agreements: Array<{ ulid: string; number: string; customer: string | null; renewal_date: string | null; days: number; status_label: string; at_risk: boolean }> }>;
}>();

const can = computed(() => usePage().props.auth.can);
const needsReason = computed(() => props.buckets.some((bucket) => bucket.agreements.length > 0) && (can.value.includes('agreements.renew') || can.value.includes('agreements.cancel')));
const reason = useForm({ reason: '' });
</script>

<template>
    <Head title="Renewals" />
    <h1 class="text-2xl font-semibold text-ink">Renewals</h1>
    <p class="mt-2 text-sm text-slate">Buckets use the day counts from agreement settings.</p>
    <SectionError class="mt-6 space-y-6">
        <section v-for="bucket in buckets" :key="bucket.days">
            <h2 class="text-lg font-semibold text-ink">Within {{ bucket.days }} days</h2>
            <p v-if="bucket.agreements.length === 0" class="mt-2 text-sm text-slate">Nothing in this window.</p>
            <ul v-else class="mt-2 divide-y divide-slate-100 rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                <li v-for="agreement in bucket.agreements" :key="agreement.ulid" class="flex flex-col gap-3 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <Link class="font-semibold text-brand" :href="`/app/agreements/${agreement.ulid}`">{{ agreement.number }}</Link>
                        <p>{{ agreement.customer }} · {{ agreement.renewal_date }} · {{ agreement.days }} days</p>
                        <Badge v-if="agreement.at_risk" tone="danger">At risk</Badge>
                        <span v-else class="text-slate">{{ agreement.status_label }}</span>
                    </div>
                    <div v-if="can.includes('agreements.renew') || can.includes('agreements.cancel')" class="flex flex-wrap gap-2">
                        <Button v-if="can.includes('agreements.renew')" type="button" @click="reason.post(`/app/agreements/${agreement.ulid}/renew`)">Renew</Button>
                        <Button v-if="can.includes('agreements.cancel')" type="button" @click="reason.post(`/app/agreements/${agreement.ulid}/lost`)">Mark lost</Button>
                    </div>
                </li>
            </ul>
        </section>
        <form v-if="needsReason" class="max-w-md" @submit.prevent>
            <Input id="renewal-reason" v-model="reason.reason" label="Reason" :error="reason.errors.reason" />
            <p class="mt-1 text-sm text-slate">Enter this before Renew or Mark lost.</p>
        </form>
    </SectionError>
</template>
