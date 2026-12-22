import { expect, test } from '@playwright/test';
import { login, logout } from './helpers';

/**
 * Alur utama end-to-end:
 * sales membuat deal → penawaran dengan diskon besar → manajer menyetujui →
 * sales mengirim penawaran → pelanggan menerima → deal MENANG.
 */
test('deal baru sampai menang lewat penawaran yang disetujui manajer', async ({ page }) => {
    // 1. Sales membuat deal baru
    await login(page, 'sales@crm.test');
    await page.getByRole('link', { name: 'Deal Baru' }).first().click();
    await page.getByLabel('Judul deal').fill('Implementasi ERP gudang baru (E2E)');
    await page.getByLabel('Pelanggan').selectOption({ label: 'PT Garuda Plastik Indonesia' });
    await page.getByLabel('Estimasi nilai (Rp)').fill('150000000');
    await page.getByRole('button', { name: 'Buat deal' }).click();
    await expect(page.getByText(/Deal DL-\d{6}-\d{4} dibuat/)).toBeVisible();
    const dealUrl = page.url();

    // 2. Penawaran dengan diskon 15% (di atas batas 10%)
    await page.getByRole('link', { name: 'Buat penawaran' }).first().click();
    await page.getByLabel('Produk baris 1').selectOption({ label: 'ERP-LIC · Lisensi ERP Cloud (per pengguna/tahun)' });
    await page.getByLabel('Jumlah baris 1').fill('20');
    await page.getByLabel('Diskon baris 1').fill('15');
    await expect(page.getByText('menunggu persetujuan manajer')).toBeVisible();
    // Pratinjau: 20 × 3.600.000 × 85% = 61.200.000 + PPN 11% = 67.932.000
    await expect(page.getByTestId('grand-total')).toHaveText('Rp 67.932.000');
    await page.getByRole('button', { name: 'Simpan & ajukan' }).click();
    await expect(page.locator('[data-status="pending_approval"]').first()).toBeVisible();
    await expect(page.getByTestId('quotation-total')).toHaveText('Rp 67.932.000');
    const quotationUrl = page.url();
    const number = (await page.getByRole('heading', { level: 1 }).textContent())!.replace('Penawaran ', '').trim();
    await logout(page);

    // 3. Manajer menyetujui dari antrean di dashboard
    await login(page, 'manager@crm.test');
    const row = page.locator('li', { hasText: number });
    await row.getByRole('button', { name: 'Setujui' }).click();
    await expect(page.getByText(`${number} disetujui.`)).toBeVisible();
    await logout(page);

    // 4. Sales mengirim penawaran -> deal otomatis maju ke Proposal
    await login(page, 'sales@crm.test');
    await page.goto(quotationUrl);
    await page.getByRole('button', { name: 'Tandai terkirim' }).click();
    await expect(page.locator('[data-status="sent"]').first()).toBeVisible();

    // 5. Pelanggan menerima -> deal menang dengan nilai = total penawaran
    page.once('dialog', (d) => d.accept());
    await page.getByRole('button', { name: 'Diterima pelanggan' }).click();
    await expect(page.getByText('deal ditandai menang')).toBeVisible();

    await page.goto(dealUrl);
    await expect(page.getByTestId('final-stage')).toHaveText(/Menang/);
    await expect(page.getByText('Rp 67.932.000').first()).toBeVisible();
});
