import { discardQueueItem, listQueue, saveQueueItem, type QueueItem } from '@/offline/queue';

export type ReplayResult = 'ok' | 'auth' | 'failed' | 'retry';

const terminal = new Set([403, 404, 409, 422]);

export function replayMessage(status: number, errors: Record<string, string[]> | null): string {
    const first = errors ? Object.values(errors).flat().find((line) => line.trim() !== '') : undefined;

    if (status === 401 || status === 419) {
        return 'Sign in again to sync the changes saved on this device.';
    }

    if (status === 403) {
        return first ?? 'This company cannot save changes right now.';
    }

    if (status === 404) {
        return 'This job is no longer on your list.';
    }

    if (status === 422) {
        return first ?? 'This job is finished. The change was not saved.';
    }

    return 'We could not reach the server. Try again when you are online.';
}

export async function sendQueued(item: QueueItem, token: string, fetchImpl: typeof fetch = fetch): Promise<{ result: ReplayResult; message: string }> {
    const headers = new Headers({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-XSRF-TOKEN': token,
    });
    let body: BodyInit;
    const path = endpoint(item);

    if (item.blob) {
        const form = new FormData();
        form.append('file', item.blob, item.type === 'signature' ? 'signature.png' : 'photo.jpg');
        Object.entries(item.body).forEach(([key, value]) => {
            if (value !== null) {
                form.append(key, String(value));
            }
        });
        form.append('client_uuid', item.client_uuid);
        body = form;
    } else {
        headers.set('Content-Type', 'application/json');
        body = JSON.stringify({ ...item.body, client_uuid: item.client_uuid });
    }

    let response: Response;

    try {
        response = await fetchImpl(path, { method: 'POST', credentials: 'same-origin', headers, body });
    } catch {
        return { result: 'retry', message: replayMessage(0, null) };
    }

    if (response.status === 401 || response.status === 419) {
        return { result: 'auth', message: replayMessage(response.status, null) };
    }

    if (response.ok) {
        return { result: 'ok', message: '' };
    }

    const errors = await readErrors(response);

    if (terminal.has(response.status)) {
        return { result: 'failed', message: replayMessage(response.status, errors) };
    }

    return { result: 'retry', message: replayMessage(response.status, errors) };
}

export async function replayQueue(userUlid: string, companyUlid: string, token: string, fetchImpl: typeof fetch = fetch): Promise<'auth' | 'done'> {
    const items = (await listQueue(userUlid, companyUlid))
        .filter((item) => item.status === 'pending' || item.status === 'syncing')
        .sort((left, right) => left.work_order_ulid.localeCompare(right.work_order_ulid) || left.created_at.localeCompare(right.created_at));

    for (const item of items) {
        item.status = 'syncing';
        await saveQueueItem(item);
        const sent = await sendQueued(item, token, fetchImpl);

        if (sent.result === 'auth') {
            item.status = 'pending';
            item.last_error = sent.message;
            await saveQueueItem(item);

            return 'auth';
        }

        if (sent.result === 'ok') {
            item.status = 'done';
            item.last_error = '';
            await saveQueueItem(item);
            continue;
        }

        item.attempts += 1;
        item.last_error = sent.message;
        item.status = sent.result === 'failed' || item.attempts >= 5 ? 'failed' : 'pending';
        await saveQueueItem(item);
    }

    return 'done';
}

export async function retryFailed(userUlid: string, companyUlid: string): Promise<void> {
    const items = await listQueue(userUlid, companyUlid);

    for (const item of items.filter((row) => row.status === 'failed')) {
        item.status = 'pending';
        item.attempts = 0;
        item.last_error = '';
        await saveQueueItem(item);
    }
}

export async function discardFailed(clientUuid: string): Promise<void> {
    await discardQueueItem(clientUuid);
}

function endpoint(item: QueueItem): string {
    const root = `/app/work-orders/${item.work_order_ulid}`;
    const checklist = item.body.checklist_item_ulid;

    if (item.type === 'note') {
        return `${root}/notes`;
    }

    if (item.type === 'checklist' && typeof checklist === 'string') {
        return `${root}/checklist/${checklist}`;
    }

    if (item.type === 'labor') {
        return `${root}/labor`;
    }

    if (item.type === 'material') {
        return `${root}/materials`;
    }

    if (item.type === 'signature') {
        return `${root}/signature`;
    }

    return `${root}/files`;
}

async function readErrors(response: Response): Promise<Record<string, string[]> | null> {
    try {
        const payload = await response.json() as { errors?: Record<string, string[]> };

        return payload.errors ?? null;
    } catch {
        return null;
    }
}
