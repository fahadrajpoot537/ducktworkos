const ulid = '[0-9A-HJKMNP-TV-Z]{26}';

const allowed = [
    /^\/app\/my-day$/,
    new RegExp(`^/app/work-orders/${ulid}$`),
];

export function isCacheablePath(path: string): boolean {
    const clean = path.split('?')[0]?.split('#')[0] ?? path;

    return allowed.some((pattern) => pattern.test(clean));
}
