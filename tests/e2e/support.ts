import { expect, type Page } from '@playwright/test';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';

export type Manifest = {
    password: string;
    admin: string;
    dispatcher: string;
    technician: string;
    technician2: string;
    accountant: string;
    superEmail: string;
    superPassword: string;
    recoveryCode: string;
    otherCustomerUlid: string;
    shopLocationUlid: string;
    pausedEmail: string;
};

export type Fixtures = {
    jpg: string;
    png: string;
    pdf: string;
    php: string;
    disguise: string;
    oversize: string;
};

export function manifest(): Manifest {
    return JSON.parse(fs.readFileSync(path.resolve('storage/framework/e2e-manifest.json'), 'utf8')) as Manifest;
}

export function writeFixtures(): Fixtures {
    const dir = path.join(os.tmpdir(), 'unitledger-e2e-files');
    fs.mkdirSync(dir, { recursive: true });
    const jpg = Buffer.from('ffd8ffe000104a46494600010101006000600000fffe003b43524541544f523a2067642d6a7065672076312e3020287573696e6720494a47204a50454720763830292c207175616c697479203d2039300affdb0043000302020302020303030304030304050805050404050a070706080c0a0c0c0b0a0b0b0d0e12100d0e110e0b0b1016101113141515150c0f171816141812141514ffdb00430103040405040509050509140d0b0d1414141414141414141414141414141414141414141414141414141414141414141414141414141414141414141414141414ffc00011080008000803012200021101031101ffc4001f0000010501010101010100000000000000000102030405060708090a0bffc400b5100002010303020403050504040000017d01020300041105122131410613516107227114328191a1082342b1c11552d1f02433627282090a161718191a25262728292a3435363738393a434445464748494a535455565758595a636465666768696a737475767778797a838485868788898a92939495969798999aa2a3a4a5a6a7a8a9aab2b3b4b5b6b7b8b9bac2c3c4c5c6c7c8c9cad2d3d4d5d6d7d8d9dae1e2e3e4e5e6e7e8e9eaf1f2f3f4f5f6f7f8f9faffc4001f0100030101010101010101010000000000000102030405060708090a0bffc400b51100020102040403040705040400010277000102031104052131061241510761711322328108144291a1b1c109233352f0156272d10a162434e125f11718191a262728292a35363738393a434445464748494a535455565758595a636465666768696a737475767778797a82838485868788898a92939495969798999aa2a3a4a5a6a7a8a9aab2b3b4b5b6b7b8b9bac2c3c4c5c6c7c8c9cad2d3d4d5d6d7d8d9dae2e3e4e5e6e7e8e9eaf2f3f4f5f6f7f8f9faffda000c03010002110311003f00f84a8a28afbd3e70ffd9', 'hex');
    const png = Buffer.from('89504e470d0a1a0a0000000d49484452000000010000000108060000001f15c4890000000a49444154789c63000100000500010d0a2db40000000049454e44ae426082', 'hex');
    const files = {
        jpg: path.join(dir, 'photo.jpg'),
        png: path.join(dir, 'photo.png'),
        pdf: path.join(dir, 'sheet.pdf'),
        php: path.join(dir, 'note.php'),
        disguise: path.join(dir, 'photo.php.jpg'),
        oversize: path.join(dir, 'huge.jpg'),
    };
    fs.writeFileSync(files.jpg, jpg);
    fs.writeFileSync(files.png, png);
    fs.writeFileSync(files.pdf, '%PDF-1.1\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n');
    fs.writeFileSync(files.php, '<?php echo 1;');
    fs.writeFileSync(files.disguise, jpg);
    fs.writeFileSync(files.oversize, Buffer.alloc(21_000, 1));

    return files;
}

export function logText(): string {
    const file = path.resolve('storage/logs/laravel.log');

    return fs.existsSync(file) ? fs.readFileSync(file, 'utf8') : '';
}

export function attachGuard(page: Page): { mute(on: boolean): void; assert(): void } {
    const problems: string[] = [];
    let muted = false;
    const allowed = new Set([403, 404, 422]);
    page.on('console', (message) => {
        if (muted || message.type() !== 'error') {
            return;
        }

        const text = message.text();

        if (/Failed to load resource|favicon|net::ERR_|status of 40[34]|status of 422|Background Sync is disabled/.test(text)) {
            return;
        }

        problems.push(text);
    });
    page.on('pageerror', (error) => {
        if (muted || /Background Sync is disabled|SyncManager/.test(error.message)) {
            return;
        }

        problems.push(error.message);
    });
    page.on('response', (response) => {
        if (muted) {
            return;
        }

        const status = response.status();

        if (status < 400 || allowed.has(status) || response.url().includes('favicon')) {
            return;
        }

        problems.push(`${status} ${response.url()}`);
    });

    return {
        mute(on: boolean) {
            muted = on;
        },
        assert() {
            expect(problems, problems.join('\n')).toEqual([]);
        },
    };
}

export async function signIn(page: Page, email: string, password: string): Promise<void> {
    await page.goto('/login');
    await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible();
    await typeInto(page, '#email', email);
    await typeInto(page, '#password', password);
    await page.getByRole('button', { name: 'Sign in' }).click();
    await page.waitForURL(/\/app/);
}

async function typeInto(page: Page, id: string, value: string): Promise<void> {
    const field = page.locator(id);
    await expect.poll(async () => {
        await field.click();
        await field.press('Control+A');
        await field.press('Backspace');
        await field.pressSequentially(value, { delay: 5 });

        return field.inputValue();
    }).toBe(value);
}

export async function signOut(page: Page): Promise<void> {
    await page.locator('header').getByRole('button').last().click();
    await page.getByRole('button', { name: 'Sign out' }).click();
    await page.waitForURL(/\/login/);
}

export async function refused(page: Page, url: string): Promise<void> {
    const response = await page.goto(url);
    expect(response?.status()).toBe(403);
    await expect(page.getByText('Your account does not have access to this part of Ductworkos.')).toBeVisible();
}
