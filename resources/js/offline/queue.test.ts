import 'fake-indexeddb/auto';
import { describe, expect, it } from 'vitest';
import { clearQueue, enqueue, listQueue, type QueueItem } from '@/offline/queue';
import { clearOfflineState } from '@/offline/register';

function item(uuid: string): QueueItem {
    return {
        client_uuid: uuid,
        type: 'note',
        work_order_ulid: '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        created_at: '2026-12-15T12:00:00.000Z',
        status: 'pending',
        attempts: 0,
        last_error: '',
        user_ulid: 'user-1',
        company_ulid: 'company-1',
        body: { body: 'Filter is clean.', visibility: 'internal' },
    };
}

describe('offline queue', () => {
    it('clears every queued change', async () => {
        await enqueue(item('11111111-1111-4111-8111-111111111111'), 1024);
        await enqueue({ ...item('22222222-2222-4222-8222-222222222222'), user_ulid: 'user-2' }, 1024);
        expect(await listQueue('user-1', 'company-1')).toHaveLength(1);
        await clearQueue();
        expect(await listQueue('user-1', 'company-1')).toHaveLength(0);
        expect(await listQueue('user-2', 'company-1')).toHaveLength(0);
    });

    it('clears the queue when offline state is reset', async () => {
        await enqueue(item('33333333-3333-4333-8333-333333333333'), 1024);
        await clearOfflineState();
        expect(await listQueue('user-1', 'company-1')).toHaveLength(0);
    });
});
