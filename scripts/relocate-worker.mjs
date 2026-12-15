import { rename, rm } from 'node:fs/promises';

await rename('public/build/sw.js', 'public/build/worker.js');
await rm('public/build/sw.mjs', { force: true });
