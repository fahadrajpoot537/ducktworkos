import { reactive } from 'vue';
import { isCacheablePath } from '@/offline/cacheable';
import { clearQueue, deleteOfflineDatabase, listQueue, type QueueItem } from '@/offline/queue';
import { discardFailed, replayQueue, retryFailed } from '@/offline/replay';

const scopeKey = 'unitledger-offline-scope';

export const offlineState = reactive({
    online: typeof navigator === 'undefined' ? true : navigator.onLine,
    pending: 0,
    failed: 0,
    needsSignIn: false,
    message: '',
    install: null as (() => Promise<void>) | null,
    items: [] as QueueItem[],
    userUlid: '',
    companyUlid: '',
});

let timer = 0;
let delay = 2000;
let listening = false;
let adopting = false;
let flushing = false;
let workerBound = false;
let activeScope = '';

export function startOffline(userUlid: string, companyUlid: string): void {
    offlineState.userUlid = userUlid;
    offlineState.companyUlid = companyUlid;
    offlineState.online = navigator.onLine;
    const scope = `${userUlid}:${companyUlid}`;
    const previous = localStorage.getItem(scopeKey);

    if (!listening) {
        listening = true;
        window.addEventListener('online', () => {
            offlineState.online = true;
            delay = 2000;
            void flush(true);
        });
        window.addEventListener('offline', () => {
            offlineState.online = false;
        });
        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            offlineState.install = async () => {
                await (event as BeforeInstallPromptEvent).prompt();
                offlineState.install = null;
            };
        });
        schedule();
    }

    void adoptScope(scope, previous);
}

async function adoptScope(scope: string, previous: string | null): Promise<void> {
    if (previous === scope) {
        await registerWorker(scope);
        await refreshOffline();

        return;
    }

    if (adopting) {
        return;
    }

    adopting = true;

    try {
        if (previous !== null) {
            const [userUlid, companyUlid] = previous.split(':');

            if (userUlid && companyUlid) {
                const waiting = (await listQueue(userUlid, companyUlid)).filter((item) => item.status !== 'done').length;

                if (waiting > 0) {
                    window.alert('Unsynced changes from the previous sign-in will be removed from this device.');
                }
            }

            await clearOfflineState();
        }

        localStorage.setItem(scopeKey, scope);
        await registerWorker(scope);
        await refreshOffline();
    } finally {
        adopting = false;
    }
}

function schedule(): void {
    window.clearTimeout(timer);
    timer = window.setTimeout(() => {
        void flush().finally(schedule);
    }, delay);
}

export async function refreshOffline(): Promise<void> {
    if (offlineState.userUlid === '' || offlineState.companyUlid === '') {
        return;
    }

    const items = await listQueue(offlineState.userUlid, offlineState.companyUlid);
    offlineState.items = items.filter((item) => item.status !== 'done');
    offlineState.pending = offlineState.items.filter((item) => item.status === 'pending' || item.status === 'syncing').length;
    offlineState.failed = offlineState.items.filter((item) => item.status === 'failed').length;
}

export async function flush(force = false): Promise<void> {
    if (flushing || !navigator.onLine || offlineState.userUlid === '' || offlineState.needsSignIn) {
        return;
    }

    flushing = true;

    try {
        const result = await replayQueue(offlineState.userUlid, offlineState.companyUlid, csrfToken());
        await refreshOffline();

        if (result === 'auth') {
            offlineState.needsSignIn = true;
            offlineState.message = 'Sign in again to sync the changes saved on this device.';

            return;
        }

        delay = offlineState.pending > 0 && !force ? Math.min(delay * 2, 30000) : 2000;
        void registerSync();
    } finally {
        flushing = false;
    }
}

export async function retryQueue(): Promise<void> {
    offlineState.needsSignIn = false;
    delay = 2000;
    await retryFailed(offlineState.userUlid, offlineState.companyUlid);
    await flush(true);
}

export async function discardItem(clientUuid: string): Promise<void> {
    await discardFailed(clientUuid);
    await refreshOffline();
}

export async function prepareLogout(): Promise<boolean> {
    await refreshOffline();
    const unsynced = offlineState.pending + offlineState.failed;

    if (unsynced > 0) {
        if (window.confirm('You have changes saved on this device. Sync them before signing out?')) {
            await flush();
            await refreshOffline();
        }

        if (offlineState.pending + offlineState.failed > 0 && !window.confirm('Unsynced changes will be removed from this device.')) {
            return false;
        }
    }

    await clearOfflineState();

    return true;
}

export async function clearOfflineState(): Promise<void> {
    await clearQueue();
    await deleteOfflineDatabase();

    if (typeof localStorage !== 'undefined') {
        localStorage.removeItem(scopeKey);
    }

    if (typeof window !== 'undefined' && 'caches' in window) {
        const keys = await caches.keys();
        await Promise.all(keys.map((key) => caches.delete(key)));
    }

    if (typeof navigator !== 'undefined' && 'serviceWorker' in navigator) {
        const registration = await navigator.serviceWorker.getRegistration();
        registration?.active?.postMessage({ type: 'clear' });
        const registrations = await navigator.serviceWorker.getRegistrations();
        await Promise.all(registrations.map((entry) => entry.unregister()));
    }

    offlineState.items = [];
    offlineState.pending = 0;
    offlineState.failed = 0;
}

export function pendingFor(workOrderUlid: string): number {
    return offlineState.items.filter((item) => item.work_order_ulid === workOrderUlid && item.status !== 'done').length;
}

export { isCacheablePath };

async function registerWorker(scope: string): Promise<void> {
    if (!('serviceWorker' in navigator)) {
        return;
    }

    activeScope = scope;
    await navigator.serviceWorker.register('/build/sw.js', { scope: '/' });
    const postScope = (): void => {
        void navigator.serviceWorker.ready.then((current) => current.active?.postMessage({ type: 'scope', activeScope }));
    };
    postScope();

    if (!workerBound) {
        workerBound = true;
        navigator.serviceWorker.addEventListener('controllerchange', postScope);
        navigator.serviceWorker.addEventListener('message', (event) => {
            const data = event.data as { type?: string } | null;

            if (data?.type === 'replay') {
                void flush(true);
            }
        });
    }

    await registerSync();
}

async function registerSync(): Promise<void> {
    const registration = await navigator.serviceWorker?.ready;
    const sync = registration as (ServiceWorkerRegistration & { sync?: { register: (tag: string) => Promise<void> } }) | undefined;
    await sync?.sync?.register('field-sync');
}

function csrfToken(): string {
    const row = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='));

    return row ? decodeURIComponent(row.slice('XSRF-TOKEN='.length)) : '';
}

interface BeforeInstallPromptEvent extends Event {
    prompt: () => Promise<void>;
}
