<script setup lang="ts">
import Button from '@/Components/ui/Button.vue';
import { discardItem, offlineState, retryQueue } from '@/offline/register';
import { ref } from 'vue';

const open = ref(false);

function discard(clientUuid: string): void {
    if (window.confirm('Remove this unsynced change from this device?')) {
        void discardItem(clientUuid);
    }
}
</script>

<template>
    <div class="relative">
        <button type="button" class="rounded-lg px-2 py-1 text-xs font-semibold ring-1 ring-line" @click="open = !open">
            {{ offlineState.online ? 'Online' : 'Offline' }}
            <span v-if="offlineState.pending + offlineState.failed > 0"> · {{ offlineState.pending }} pending<span v-if="offlineState.failed > 0">, {{ offlineState.failed }} failed</span></span>
        </button>
        <div v-if="open" class="absolute right-0 z-30 mt-2 w-80 rounded-xl bg-white p-3 text-sm shadow-lg ring-1 ring-line">
            <p v-if="offlineState.needsSignIn" class="text-red-800">{{ offlineState.message }}</p>
            <p v-else-if="!offlineState.online">Saved on this device. It will sync when you are online.</p>
            <p v-else-if="offlineState.pending + offlineState.failed === 0">Nothing is waiting to sync.</p>
            <ul class="mt-2 max-h-64 space-y-2 overflow-y-auto">
                <li v-for="item in offlineState.items" :key="item.client_uuid" class="rounded-lg bg-canvas p-2">
                    <p class="font-semibold">{{ item.type }} · {{ item.status }}</p>
                    <p v-if="item.last_error" class="text-red-800">{{ item.last_error }}</p>
                    <button v-if="item.status === 'failed'" type="button" class="mt-1 text-xs font-semibold text-brand" @click="discard(item.client_uuid)">Discard</button>
                </li>
            </ul>
            <div class="mt-3 flex flex-wrap gap-2">
                <Button v-if="offlineState.failed > 0" type="button" @click="retryQueue">Retry failed</Button>
                <Button v-if="offlineState.install" type="button" variant="ghost" @click="offlineState.install?.()">Install app</Button>
            </div>
        </div>
    </div>
</template>
