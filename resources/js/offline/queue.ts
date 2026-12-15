export type QueueStatus = 'pending' | 'syncing' | 'failed' | 'done';

export type QueueType = 'note' | 'checklist' | 'labor' | 'material' | 'photo' | 'signature';

export type QueueBody = Record<string, string | number | boolean | null>;

export type QueueItem = {
    client_uuid: string;
    type: QueueType;
    work_order_ulid: string;
    created_at: string;
    status: QueueStatus;
    attempts: number;
    last_error: string;
    user_ulid: string;
    company_ulid: string;
    body: QueueBody;
    blob?: Blob;
};

const databaseName = 'unitledger-offline';
const storeName = 'queue';

function database(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(databaseName, 1);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains(storeName)) {
                db.createObjectStore(storeName, { keyPath: 'client_uuid' });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error ?? new Error('The offline store could not be opened.'));
    });
}

function run<T>(mode: IDBTransactionMode, work: (store: IDBObjectStore) => IDBRequest<T>): Promise<T> {
    return database().then((db) => new Promise((resolve, reject) => {
        const transaction = db.transaction(storeName, mode);
        const request = work(transaction.objectStore(storeName));
        transaction.oncomplete = () => {
            db.close();
            resolve(request.result);
        };
        transaction.onerror = () => {
            db.close();
            reject(transaction.error ?? new Error('The offline store could not be updated.'));
        };
    }));
}

export function queueScope(userUlid: string, companyUlid: string): { user_ulid: string; company_ulid: string } {
    return { user_ulid: userUlid, company_ulid: companyUlid };
}

export async function enqueue(item: QueueItem, maxBytes: number): Promise<void> {
    if (item.blob && item.blob.size > maxBytes) {
        throw new Error('That file is too large to save on this device.');
    }

    const stored: QueueItem = {
        ...item,
        status: 'pending',
        attempts: 0,
        last_error: '',
    };
    await run('readwrite', (store) => store.put(stored));
}

export async function listQueue(userUlid: string, companyUlid: string): Promise<QueueItem[]> {
    const rows = await run<QueueItem[]>('readonly', (store) => store.getAll());
    return rows
        .filter((row) => row.user_ulid === userUlid && row.company_ulid === companyUlid)
        .sort((left, right) => left.created_at.localeCompare(right.created_at) || left.work_order_ulid.localeCompare(right.work_order_ulid));
}

export async function saveQueueItem(item: QueueItem): Promise<void> {
    await run('readwrite', (store) => store.put(item));
}

export async function discardQueueItem(clientUuid: string): Promise<void> {
    await run('readwrite', (store) => store.delete(clientUuid));
}

export async function clearQueue(): Promise<void> {
    await run('readwrite', (store) => store.clear());
}

export async function deleteOfflineDatabase(): Promise<void> {
    await new Promise<void>((resolve, reject) => {
        const request = indexedDB.deleteDatabase(databaseName);
        request.onsuccess = () => resolve();
        request.onerror = () => reject(request.error ?? new Error('The offline store could not be cleared.'));
        request.onblocked = () => resolve();
    });
}
