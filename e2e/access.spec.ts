import { expect, test } from '@playwright/test';
import { login } from './helpers';

test('sales tidak melihat menu manajer dan ditolak membuka laporan', async ({ page }) => {
    await login(page, 'sales@crm.test');
    const nav = page.getByRole('navigation', { name: 'Navigasi utama' });
    await expect(nav.getByRole('link', { name: 'Pipeline' })).toBeVisible();
    await expect(nav.getByRole('link', { name: 'Laporan' })).toHaveCount(0);
    await expect(nav.getByRole('link', { name: 'Target Penjualan' })).toHaveCount(0);

    const response = await page.goto('/reports');
    expect(response?.status()).toBe(403);
});

test('manajer melihat laporan dan target', async ({ page }) => {
    await login(page, 'manager@crm.test');
    await page.getByRole('link', { name: 'Laporan' }).click();
    await expect(page.getByRole('heading', { name: 'Laporan penjualan' })).toBeVisible();
    await page.getByRole('link', { name: 'Target Penjualan' }).click();
    await expect(page.getByRole('heading', { name: 'Target penjualan' })).toBeVisible();
});

test('memindah tahap deal di papan kanban tanpa drag (pilihan "Pindah ke")', async ({ page }) => {
    await login(page, 'sales@crm.test');
    await page.goto('/pipeline');
    const card = page.locator('[data-column="qualification"] li[data-deal]').first();
    const number = await card.getAttribute('data-deal');
    await card.getByLabel(`Pindah tahap ${number}`).selectOption({ label: 'Negosiasi' });

    await expect(page.getByText(`Deal ${number} dipindah ke Negosiasi.`)).toBeVisible();
    await expect(page.locator(`[data-column="negotiation"] li[data-deal="${number}"]`)).toBeVisible();
});

test('pesan jelas saat deal sudah diubah di tab lain (optimistic locking)', async ({ browser }) => {
    const ctx = await browser.newContext();
    const a = await ctx.newPage();
    await login(a, 'sales@crm.test');
    await a.goto('/pipeline');
    const b = await ctx.newPage();
    await b.goto('/pipeline');

    const number = await a.locator('[data-column="qualification"] li[data-deal]').first().getAttribute('data-deal');
    await a.getByLabel(`Pindah tahap ${number}`).selectOption({ label: 'Proposal' });
    await expect(a.getByText(`Deal ${number} dipindah ke Proposal.`)).toBeVisible();

    // Tab B masih memegang versi lama
    await b.getByLabel(`Pindah tahap ${number}`).selectOption({ label: 'Negosiasi' });
    await expect(b.getByText('baru saja diubah pengguna lain')).toBeVisible();
    await expect(b.locator(`[data-column="proposal"] li[data-deal="${number}"]`)).toBeVisible();
    await ctx.close();
});
