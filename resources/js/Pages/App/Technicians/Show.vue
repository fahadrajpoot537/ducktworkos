<script lang="ts">
import AppLayout from '@/Layouts/AppLayout.vue';

export default { layout: AppLayout };
</script>

<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import Input from '@/Components/ui/Input.vue';
import { Deferred, Head, router, useForm } from '@inertiajs/vue3';
import { watch } from 'vue';

const props = defineProps<{
    technician: {
        ulid: string;
        first_name: string;
        last_name: string;
        email: string | null;
        phone: string | null;
        employee_code: string | null;
        status: string;
        hired_at: string | null;
        notes: string | null;
        user_ulid: string | null;
        skills: Array<{ skill: string; name: string; proficiency: number; certification_number: string | null }>;
    };
    catalog: Array<{ ulid: string; name: string; category: string | null }>;
    availability?: Array<{ weekday: number; start_time: string; end_time: string; effective_from: string | null; effective_to: string | null }>;
    timeOff?: Array<{ ulid: string; starts_at: string; ends_at: string; type: string; note: string | null }>;
}>();

const days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
const profile = useForm({
    first_name: props.technician.first_name,
    last_name: props.technician.last_name,
    email: props.technician.email ?? '',
    phone: props.technician.phone ?? '',
    employee_code: props.technician.employee_code ?? '',
    hired_at: props.technician.hired_at ?? '',
    notes: props.technician.notes ?? '',
    active: props.technician.status === 'active',
    user_ulid: props.technician.user_ulid ?? '',
    password: '',
    password_confirmation: '',
    skills: props.technician.skills.map((skill) => ({
        skill: skill.skill,
        proficiency: skill.proficiency,
        certification_number: skill.certification_number ?? '',
    })),
    status: '',
});
profile.transform((data) => ({
    first_name: data.first_name,
    last_name: data.last_name,
    email: data.email,
    phone: data.phone,
    employee_code: data.employee_code,
    hired_at: data.hired_at,
    notes: data.notes,
    active: data.active,
    user_ulid: data.user_ulid,
    password: data.password,
    password_confirmation: data.password_confirmation,
    skills: data.skills,
}));
const grid = useForm({
    rules: days.map((_, index) => ({
        weekday: index + 1,
        start_time: '',
        end_time: '',
        effective_from: null as string | null,
        effective_to: null as string | null,
    })),
});

watch(() => props.availability, (rules) => {
    rules?.forEach((rule) => {
        const slot = grid.rules[rule.weekday - 1];

        if (slot) {
            slot.start_time = rule.start_time;
            slot.end_time = rule.end_time;
            slot.effective_from = rule.effective_from;
            slot.effective_to = rule.effective_to;
        }
    });
}, { immediate: true });
const off = useForm({ starts_at: '', ends_at: '', type: 'vacation', note: '' });
const reason = useForm({ reason: '' });
const activate = useForm({ status: '' });
activate.transform(() => ({}));

function toggleSkill(ulid: string): void {
    const existing = profile.skills.findIndex((skill) => skill.skill === ulid);

    if (existing >= 0) {
        profile.skills.splice(existing, 1);
        return;
    }

    profile.skills.push({ skill: ulid, proficiency: 3, certification_number: '' });
}

function saveGrid(): void {
    grid.rules = grid.rules.filter((rule) => rule.start_time !== '' && rule.end_time !== '');
    grid.put(`/app/technicians/${props.technician.ulid}/availability`);
}
</script>

<template>
    <Head :title="`${technician.first_name} ${technician.last_name}`" />
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ technician.first_name }} {{ technician.last_name }}</h1>
        <span class="rounded-full bg-canvas px-3 py-1 text-xs font-semibold uppercase">{{ technician.status }}</span>
    </div>
    <p v-if="technician.user_ulid" class="mt-2 text-sm text-slate-600">Signs in with {{ technician.email }}.</p>
    <p v-else class="mt-2 text-sm text-slate-600">Set a password below. After you save, this person can sign in with the email and that password.</p>
    <form class="mt-6 grid gap-3 md:grid-cols-2" @submit.prevent="profile.put(`/app/technicians/${technician.ulid}`)">
        <Input id="first_name" v-model="profile.first_name" label="First name" :error="profile.errors.first_name" />
        <Input id="last_name" v-model="profile.last_name" label="Last name" :error="profile.errors.last_name" />
        <Input id="email" v-model="profile.email" label="Email" :error="profile.errors.email" />
        <Input id="phone" v-model="profile.phone" label="Phone" :error="profile.errors.phone" />
        <Input id="employee_code" v-model="profile.employee_code" label="Employee code" :error="profile.errors.employee_code" />
        <Input v-if="!technician.user_ulid" id="password" v-model="profile.password" type="password" label="Password" :error="profile.errors.password" />
        <Input v-if="!technician.user_ulid" id="password_confirmation" v-model="profile.password_confirmation" type="password" label="Confirm password" :error="profile.errors.password_confirmation" />
        <label class="flex items-center gap-2 text-sm"><input v-model="profile.active" type="checkbox"> Active seat</label>
        <p v-if="profile.errors.status" class="text-sm text-red-700 md:col-span-2">{{ profile.errors.status }}</p>
        <fieldset class="md:col-span-2">
            <legend class="text-sm font-medium">Skills</legend>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                <label v-for="skill in catalog" :key="skill.ulid" class="flex items-center justify-between gap-3 rounded-lg bg-surface px-3 py-2 text-sm ring-1 ring-line">
                    <span><input type="checkbox" class="mr-2" :checked="profile.skills.some((item) => item.skill === skill.ulid)" @change="toggleSkill(skill.ulid)">{{ skill.name }}</span>
                    <select
                        v-if="profile.skills.some((item) => item.skill === skill.ulid)"
                        class="rounded border border-line px-2 py-1"
                        :value="profile.skills.find((item) => item.skill === skill.ulid)?.proficiency"
                        @change="profile.skills.find((item) => item.skill === skill.ulid)!.proficiency = Number(($event.target as HTMLSelectElement).value)"
                    >
                        <option v-for="level in [1, 2, 3, 4, 5]" :key="level" :value="level">{{ level }}</option>
                    </select>
                </label>
            </div>
        </fieldset>
        <div class="md:col-span-2">
            <Button type="submit" :disabled="profile.processing">Save technician</Button>
        </div>
    </form>
    <form class="mt-6 flex flex-wrap items-end gap-3" @submit.prevent="reason.post(`/app/technicians/${technician.ulid}/deactivate`)">
        <Input id="reason" v-model="reason.reason" label="Deactivate reason" :error="reason.errors.reason" />
        <Button type="submit" variant="danger" :disabled="reason.processing">Deactivate</Button>
        <Button type="button" variant="ghost" :disabled="activate.processing" @click="activate.post(`/app/technicians/${technician.ulid}/activate`)">Activate</Button>
        <p v-if="activate.errors.status" class="w-full text-sm text-red-700">{{ activate.errors.status }}</p>
    </form>
    <Deferred data="availability">
        <template #fallback><p class="mt-8 text-sm text-muted">Loading availability…</p></template>
        <form class="mt-8" @submit.prevent="saveGrid">
            <h2 class="font-semibold">Weekly availability</h2>
            <div class="mt-3 grid gap-2">
                <div v-for="day in days" :key="day" class="grid grid-cols-[4rem_1fr_1fr] items-center gap-2 text-sm">
                    <span>{{ day }}</span>
                    <input v-model="grid.rules[days.indexOf(day)]!.start_time" type="time" class="rounded-lg border border-line px-2 py-1">
                    <input v-model="grid.rules[days.indexOf(day)]!.end_time" type="time" class="rounded-lg border border-line px-2 py-1">
                </div>
            </div>
            <Button class="mt-3" type="submit" :disabled="grid.processing">Save availability</Button>
        </form>
    </Deferred>
    <Deferred data="timeOff">
        <template #fallback><p class="mt-8 text-sm text-muted">Loading time off…</p></template>
        <div class="mt-8">
            <h2 class="font-semibold">Time off</h2>
            <ul class="mt-2 space-y-2 text-sm">
                <li v-for="item in timeOff" :key="item.ulid" class="flex items-center justify-between rounded-lg bg-surface px-3 py-2 ring-1 ring-line">
                    <span>{{ item.type }} · {{ item.starts_at }} → {{ item.ends_at }}</span>
                    <button type="button" class="text-red-700" @click="router.delete(`/app/technicians/${technician.ulid}/time-off/${item.ulid}`)">Remove</button>
                </li>
                <li v-if="!timeOff?.length" class="text-muted">No time off scheduled.</li>
            </ul>
            <form class="mt-3 grid gap-3 md:grid-cols-4" @submit.prevent="off.post(`/app/technicians/${technician.ulid}/time-off`)">
                <Input id="starts_at" v-model="off.starts_at" type="datetime-local" label="Starts" :error="off.errors.starts_at" />
                <Input id="ends_at" v-model="off.ends_at" type="datetime-local" label="Ends" :error="off.errors.ends_at" />
                <label class="text-sm">
                    <span class="font-medium">Type</span>
                    <select v-model="off.type" class="mt-1.5 w-full rounded-lg border border-line px-3 py-2">
                        <option value="vacation">Vacation</option>
                        <option value="sick">Sick</option>
                        <option value="training">Training</option>
                        <option value="other">Other</option>
                    </select>
                </label>
                <div class="flex items-end"><Button type="submit" :disabled="off.processing">Add time off</Button></div>
            </form>
        </div>
    </Deferred>
</template>
