/**
 * Aturan bisnis CRM versi TypeScript untuk MODE DEMO.
 * Setiap metode di sini adalah salinan dari service Laravel:
 *   DealService, QuotationService, SalesMetrics, Present (app/Services, app/Support).
 * Jika aturan di PHP berubah, ubah juga di sini (dan tes di __tests__/demo-domain.test.ts).
 */
import { quotationTotals } from '@/lib/quotation';
import type { ActivityType, DealStage, QuotationStatus, Role } from '@/types';
import type { ActivityRowDb, DealRowDb, DemoDb, QuotationRowDb, UserRow } from './types';

/** Error validasi (setara ValidationException::withMessages). */
export class DomainError extends Error {
    constructor(
        public field: string,
        message: string,
    ) {
        super(message);
    }
}
/** Optimistic locking gagal (setara StaleDealException) -> pesan flash error. */
export class StaleError extends Error {}

export const ROLE_LABEL: Record<Role, string> = { manager: 'Manajer Penjualan', sales: 'Sales' };
export const STAGES: DealStage[] = ['prospecting', 'qualification', 'proposal', 'negotiation', 'won', 'lost'];
export const OPEN_STAGES: DealStage[] = ['prospecting', 'qualification', 'proposal', 'negotiation'];
export const STAGE_LABEL: Record<DealStage, string> = {
    prospecting: 'Prospek',
    qualification: 'Kualifikasi',
    proposal: 'Proposal',
    negotiation: 'Negosiasi',
    won: 'Menang',
    lost: 'Kalah',
};
export const STAGE_PROBABILITY: Record<DealStage, number> = { prospecting: 10, qualification: 25, proposal: 50, negotiation: 75, won: 100, lost: 0 };
export const QUOTATION_LABEL: Record<QuotationStatus, string> = {
    draft: 'Draf',
    pending_approval: 'Menunggu Persetujuan',
    approved: 'Siap Dikirim',
    sent: 'Terkirim',
    accepted: 'Diterima',
    rejected: 'Ditolak Pelanggan',
    expired: 'Kedaluwarsa',
    cancelled: 'Dibatalkan',
};
export const QUOTATION_OPEN: QuotationStatus[] = ['draft', 'pending_approval', 'approved', 'sent'];
export const ACTIVITY_LABEL: Record<ActivityType, string> = { call: 'Telepon', meeting: 'Pertemuan', email: 'Email', task: 'Tugas' };

export const isOpenStage = (s: DealStage) => OPEN_STAGES.includes(s);
/** Sama dengan DealStage::canMoveTo(). */
export const canMoveTo = (from: DealStage, to: DealStage) => isOpenStage(from) && to !== from && to !== 'won';

// ---------------------------------------------------------------- waktu (WIB)
const DAY = 24 * 3600e3;
/** Tanggal "YYYY-MM-DD" untuk saat ini (atau epoch ms) di WIB. */
export const todayWib = (now = Date.now()) => new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Jakarta' }).format(new Date(now));
export const dateWib = (ms: number) => todayWib(ms);
export const addDays = (date: string, days: number) => {
    const d = new Date(`${date}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + days);
    return d.toISOString().slice(0, 10);
};
/** "2026-12" -> 31 */
const daysInMonth = (period: string) => new Date(Date.UTC(Number(period.slice(0, 4)), Number(period.slice(5, 7)), 0)).getUTCDate();
export const shiftMonth = (period: string, months: number) => {
    const d = new Date(Date.UTC(Number(period.slice(0, 4)), Number(period.slice(5, 7)) - 1 + months, 1));
    return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
};
/** Jumlah hari kalender antara dua waktu (seperti DATEDIFF MySQL pada tanggal lokal). */
const dateDiff = (later: number, earlier: number) => Math.round((Date.parse(dateWib(later)) - Date.parse(dateWib(earlier))) / DAY);
/** "2026-12-14T09:00" (input datetime-local, WIB) -> epoch ms */
export const parseLocal = (v: string) => Date.parse(`${v.length === 16 ? `${v}:00` : v}+07:00`);

export class Crm {
    constructor(public db: DemoDb) {}

    private id() {
        return this.db.seq++;
    }

    /** Semua perubahan atau tidak sama sekali (setara DB::transaction). */
    transaction<T>(fn: () => T): T {
        const backup = JSON.stringify(this.db);
        try {
            return fn();
        } catch (e) {
            Object.assign(this.db, JSON.parse(backup));
            throw e;
        }
    }

    // ------------------------------------------------------------ lookup
    user(id: number) {
        return this.db.users.find((u) => u.id === id)!;
    }
    customer(id: number) {
        return this.db.customers.find((c) => c.id === id)!;
    }
    deal(id: number) {
        return this.db.deals.find((d) => d.id === id)!;
    }
    quotationsOf(dealId: number) {
        return this.db.quotations.filter((q) => q.deal_id === dealId).sort((a, b) => b.id - a.id);
    }
    canView(user: UserRow, deal: DealRowDb) {
        return user.role === 'manager' || deal.owner_id === user.id;
    }
    canUpdate(user: UserRow, deal: DealRowDb) {
        return this.canView(user, deal) && isOpenStage(deal.stage);
    }

    /** DL-202612-0007: berurutan per bulan per jenis dokumen (DocumentNumber::next). */
    nextNumber(prefix: string, existing: { number: string }[]) {
        const base = `${prefix}-${todayWib().slice(0, 7).replace('-', '')}-`;
        const last = existing
            .map((d) => d.number)
            .filter((n) => n.startsWith(base))
            .sort()
            .at(-1);
        return base + String(last ? Number(last.slice(base.length)) + 1 : 1).padStart(4, '0');
    }

    notify(userIds: number[], kind: string, title: string, message: string, route: string, params: Record<string, string | number>) {
        for (const user_id of userIds) {
            if (!this.user(user_id)?.is_active) continue;
            this.db.notifications.push({ id: `n${this.id()}`, user_id, data: { kind, title, message, route, params }, read_at: null, created_at: Date.now() });
        }
    }
    managersExcept(userId: number) {
        return this.db.users.filter((u) => u.is_active && u.role === 'manager' && u.id !== userId).map((u) => u.id);
    }

    // ================================================================ DealService
    createDeal(
        data: Omit<
            DealRowDb,
            'id' | 'number' | 'stage_changed_at' | 'closed_at' | 'lock_version' | 'created_at' | 'updated_at' | 'lost_reason' | 'lost_note' | 'won_quotation_id'
        >,
        by: UserRow,
    ) {
        if (!isOpenStage(data.stage)) throw new DomainError('stage', 'Deal baru harus dimulai dari tahap yang masih terbuka.');
        const now = Date.now();
        const deal: DealRowDb = {
            ...data,
            id: this.id(),
            number: this.nextNumber('DL', this.db.deals),
            lost_reason: null,
            lost_note: null,
            won_quotation_id: null,
            stage_changed_at: now,
            closed_at: null,
            lock_version: 0,
            created_at: now,
            updated_at: now,
        };
        this.db.deals.push(deal);
        this.log(deal, null, deal.stage, by, 'Deal dibuat');
        if (deal.owner_id !== by.id) this.notifyAssigned(deal, by);
        return deal;
    }

    moveStage(deal: DealRowDb, to: DealStage, expectedVersion: number, by: UserRow, lostReason: string | null = null, note: string | null = null) {
        if (deal.lock_version !== expectedVersion) throw new StaleError(this.staleMessage(deal));
        if (to === 'won') throw new DomainError('stage', 'Deal hanya bisa dimenangkan dengan menandai penawaran "Diterima" pelanggan.');
        if (!canMoveTo(deal.stage, to)) throw new DomainError('stage', `Deal pada tahap ${STAGE_LABEL[deal.stage]} tidak bisa dipindah ke ${STAGE_LABEL[to]}.`);
        if (to === 'lost' && !this.db.config.lost_reasons.includes(lostReason ?? '')) throw new DomainError('lost_reason', 'Pilih alasan deal kalah.');

        const from = deal.stage;
        this.touch(deal, { stage: to, stage_changed_at: Date.now() });
        if (to === 'lost') {
            Object.assign(deal, { lost_reason: lostReason, lost_note: note || null, closed_at: Date.now() });
            this.log(deal, from, to, by, `${lostReason}. ${note ?? ''}`.replace(/[. ]+$/, ''));
            for (const q of this.db.quotations.filter((x) => x.deal_id === deal.id && QUOTATION_OPEN.includes(x.status))) {
                Object.assign(q, { status: 'cancelled', decided_at: Date.now(), review_note: 'Dibatalkan otomatis: deal kalah' });
            }
        } else this.log(deal, from, to, by, note);
    }

    reopen(deal: DealRowDb, by: UserRow) {
        if (deal.stage !== 'lost') throw new DomainError('stage', 'Hanya deal yang kalah yang bisa dibuka kembali.');
        this.touch(deal, { stage: 'qualification', stage_changed_at: Date.now(), lost_reason: null, lost_note: null, closed_at: null });
        this.log(deal, 'lost', 'qualification', by, 'Dibuka kembali oleh manajer');
    }

    reassign(deal: DealRowDb, newOwner: UserRow, by: UserRow) {
        if (newOwner.id === deal.owner_id) return;
        if (!newOwner.is_active) throw new DomainError('owner_id', 'Pengguna tujuan tidak aktif.');
        this.touch(deal, { owner_id: newOwner.id });
        this.db.activities.filter((a) => a.deal_id === deal.id && !a.done_at).forEach((a) => (a.owner_id = newOwner.id));
        this.notifyAssigned(deal, by);
    }

    private markWon(deal: DealRowDb, q: QuotationRowDb, by: UserRow) {
        const from = deal.stage;
        this.touch(deal, { stage: 'won', stage_changed_at: Date.now(), closed_at: Date.now(), amount: q.total, won_quotation_id: q.id });
        this.log(deal, from, 'won', by, `Penawaran ${q.number} diterima pelanggan`);
        const owner = this.user(deal.owner_id);
        this.notify(
            this.managersExcept(by.id),
            'deal_won',
            'Deal menang 🎉',
            `${deal.title} (${this.customer(deal.customer_id).name}) senilai Rp ${deal.amount.toLocaleString('id-ID')} dimenangkan ${owner.name}.`,
            'deals.show',
            { deal: deal.id },
        );
    }

    private syncWithSentQuotation(deal: DealRowDb, q: QuotationRowDb, by: UserRow) {
        const advance = OPEN_STAGES.indexOf(deal.stage) < OPEN_STAGES.indexOf('proposal');
        const from = deal.stage;
        this.touch(deal, advance ? { amount: q.total, stage: 'proposal', stage_changed_at: Date.now() } : { amount: q.total });
        if (advance) this.log(deal, from, 'proposal', by, `Otomatis: penawaran ${q.number} dikirim`);
    }

    /** Setara UPDATE ... SET lock_version = lock_version + 1. */
    private touch(deal: DealRowDb, changes: Partial<DealRowDb>) {
        Object.assign(deal, changes, { lock_version: deal.lock_version + 1, updated_at: Date.now() });
    }
    private log(deal: DealRowDb, from: DealStage | null, to: DealStage, by: UserRow, note: string | null) {
        this.db.histories.push({
            id: this.id(),
            deal_id: deal.id,
            from_stage: from,
            to_stage: to,
            amount: deal.amount,
            user_id: by.id,
            note: note || null,
            created_at: Date.now(),
        });
    }
    private notifyAssigned(deal: DealRowDb, by: UserRow) {
        this.notify([deal.owner_id], 'deal_assigned', 'Deal baru untuk Anda', `${by.name} menyerahkan deal ${deal.number}: ${deal.title}.`, 'deals.show', {
            deal: deal.id,
        });
    }
    staleMessage(deal: DealRowDb) {
        return `Deal ${deal.number} baru saja diubah pengguna lain. Halaman sudah dimuat ulang, silakan cek lalu ulangi.`;
    }

    // ================================================================ QuotationService
    private ensureDealOpen(deal: DealRowDb) {
        if (!isOpenStage(deal.stage)) throw new DomainError('status', `Deal ${deal.number} sudah ${STAGE_LABEL[deal.stage]}, penawaran tidak bisa diproses.`);
    }
    private ensureStatus(q: QuotationRowDb, expected: QuotationStatus, message: string) {
        if (q.status !== expected) throw new DomainError('status', message);
    }
    private ensureNotExpired(q: QuotationRowDb) {
        if (q.valid_until < todayWib()) throw new DomainError('status', 'Penawaran sudah melewati masa berlaku. Buat revisi baru.');
    }
    needsApproval(q: QuotationRowDb) {
        return q.max_discount_percent > this.db.config.discount_approval_threshold;
    }

    createQuotation(deal: DealRowDb, lines: Line[], data: { valid_until?: string; notes?: string | null }, by: UserRow) {
        this.ensureDealOpen(deal);
        const q: QuotationRowDb = {
            id: this.id(),
            number: this.nextNumber('QUO', this.db.quotations),
            deal_id: deal.id,
            created_by: by.id,
            status: 'draft',
            valid_until: data.valid_until ?? addDays(todayWib(), this.db.config.quotation_valid_days),
            subtotal: 0,
            discount_total: 0,
            tax_rate: this.db.config.tax_rate,
            tax_amount: 0,
            total: 0,
            max_discount_percent: 0,
            notes: data.notes ?? null,
            approved_by: null,
            submitted_at: null,
            approved_at: null,
            sent_at: null,
            decided_at: null,
            review_note: null,
            created_at: Date.now(),
        };
        this.db.quotations.push(q);
        this.replaceItems(q, lines);
        return q;
    }

    updateQuotation(q: QuotationRowDb, lines: Line[], data: { valid_until: string; notes: string | null }) {
        this.ensureStatus(q, 'draft', 'Hanya penawaran draf yang bisa diubah.');
        Object.assign(q, { valid_until: data.valid_until, notes: data.notes });
        this.replaceItems(q, lines);
    }

    submit(q: QuotationRowDb, by: UserRow) {
        this.ensureStatus(q, 'draft', 'Penawaran ini sudah diajukan.');
        this.ensureDealOpen(this.deal(q.deal_id));
        if (q.valid_until < todayWib()) throw new DomainError('valid_until', 'Tanggal berlaku sudah lewat. Ubah dulu tanggal berlakunya.');
        if (!this.needsApproval(q)) {
            Object.assign(q, { status: 'approved', submitted_at: Date.now(), approved_at: Date.now(), review_note: null });
            return;
        }
        Object.assign(q, { status: 'pending_approval', submitted_at: Date.now(), review_note: null });
        const pct = `${q.max_discount_percent.toLocaleString('id-ID', { maximumFractionDigits: 2 })}%`;
        this.notify(
            this.managersExcept(by.id),
            'quotation_pending',
            'Persetujuan diskon dibutuhkan',
            `${by.name} mengajukan ${q.number} dengan diskon hingga ${pct}.`,
            'quotations.show',
            { quotation: q.id },
        );
    }

    approve(q: QuotationRowDb, manager: UserRow) {
        this.ensureStatus(q, 'pending_approval', 'Penawaran ini tidak sedang menunggu persetujuan.');
        if (q.created_by === manager.id) throw new DomainError('status', 'Anda tidak boleh menyetujui penawaran buatan sendiri. Minta manajer lain.');
        Object.assign(q, { status: 'approved', approved_by: manager.id, approved_at: Date.now() });
        this.notifyCreator(q, 'quotation_approved', 'Diskon disetujui', `${manager.name} menyetujui ${q.number}. Penawaran siap dikirim ke pelanggan.`);
    }

    rejectDiscount(q: QuotationRowDb, manager: UserRow, note: string) {
        this.ensureStatus(q, 'pending_approval', 'Penawaran ini tidak sedang menunggu persetujuan.');
        Object.assign(q, { status: 'draft', review_note: note, submitted_at: null });
        this.notifyCreator(q, 'quotation_returned', 'Diskon perlu direvisi', `${manager.name} mengembalikan ${q.number}: ${note}`);
    }

    markSent(q: QuotationRowDb, by: UserRow) {
        this.ensureStatus(q, 'approved', 'Penawaran harus berstatus "Siap Dikirim".');
        this.ensureDealOpen(this.deal(q.deal_id));
        this.ensureNotExpired(q);
        Object.assign(q, { status: 'sent', sent_at: Date.now() });
        this.syncWithSentQuotation(this.deal(q.deal_id), q, by);
    }

    accept(q: QuotationRowDb, by: UserRow) {
        const deal = this.deal(q.deal_id);
        this.ensureStatus(q, 'sent', 'Hanya penawaran yang sudah dikirim yang bisa ditandai diterima.');
        this.ensureDealOpen(deal);
        this.ensureNotExpired(q);
        Object.assign(q, { status: 'accepted', decided_at: Date.now() });
        for (const other of this.db.quotations.filter((x) => x.deal_id === deal.id && x.id !== q.id && QUOTATION_OPEN.includes(x.status))) {
            Object.assign(other, { status: 'cancelled', decided_at: Date.now(), review_note: `Digantikan ${q.number}` });
        }
        this.markWon(deal, q, by);
    }

    markRejected(q: QuotationRowDb, note: string) {
        this.ensureStatus(q, 'sent', 'Hanya penawaran yang sudah dikirim yang bisa ditandai ditolak.');
        Object.assign(q, { status: 'rejected', decided_at: Date.now(), review_note: note });
    }

    cancel(q: QuotationRowDb) {
        if (!QUOTATION_OPEN.includes(q.status)) throw new DomainError('status', 'Penawaran ini sudah final dan tidak bisa dibatalkan.');
        Object.assign(q, { status: 'cancelled', decided_at: Date.now() });
    }

    duplicate(q: QuotationRowDb, by: UserRow) {
        const lines = this.db.quotation_items
            .filter((i) => i.quotation_id === q.id)
            .map(({ product_id, description, quantity, unit_price, discount_percent }) => ({
                product_id,
                description,
                quantity,
                unit_price,
                discount_percent,
            }));
        return this.createQuotation(this.deal(q.deal_id), lines, { notes: q.notes }, by);
    }

    /** Dijalankan saat demo dibuka (pengganti scheduler quotations:expire). */
    expireOverdue() {
        const today = todayWib();
        for (const q of this.db.quotations.filter((x) => (x.status === 'approved' || x.status === 'sent') && x.valid_until < today)) {
            Object.assign(q, { status: 'expired', decided_at: Date.now() });
            this.notifyCreator(
                q,
                'quotation_expired',
                'Penawaran kedaluwarsa',
                `${q.number} melewati masa berlaku. Buat revisi jika pelanggan masih berminat.`,
            );
        }
    }

    private replaceItems(q: QuotationRowDb, lines: Line[]) {
        if (!lines.length) throw new DomainError('items', 'Penawaran minimal berisi satu produk.');
        this.db.quotation_items = this.db.quotation_items.filter((i) => i.quotation_id !== q.id);
        const normalized = lines.map((l) => ({
            product_id: l.product_id,
            description: l.description || this.db.products.find((p) => p.id === l.product_id)?.name || null,
            quantity: l.quantity,
            unit_price: l.unit_price,
            discount_percent: Math.round(l.discount_percent * 100) / 100,
        }));
        const totals = quotationTotals(normalized, q.tax_rate);
        normalized.forEach((l, i) => this.db.quotation_items.push({ ...l, id: this.id(), quotation_id: q.id, line_total: totals.lines[i] }));
        Object.assign(q, {
            subtotal: totals.subtotal,
            discount_total: totals.discount_total,
            tax_amount: totals.tax_amount,
            total: totals.total,
            max_discount_percent: totals.max_discount_percent,
        });
    }
    private notifyCreator(q: QuotationRowDb, kind: string, title: string, message: string) {
        this.notify([q.created_by], kind, title, message, 'quotations.show', { quotation: q.id });
    }

    // ================================================================ SalesMetrics
    private closed(stage: DealStage, from: string, to: string, userIds: number[] | null) {
        return this.db.deals.filter(
            (d) => d.stage === stage && d.closed_at && dateWib(d.closed_at) >= from && dateWib(d.closed_at) <= to && (!userIds || userIds.includes(d.owner_id)),
        );
    }
    wonAmount(from: string, to: string, userIds: number[] | null = null) {
        return this.closed('won', from, to, userIds).reduce((s, d) => s + d.amount, 0);
    }
    target(period: string, userIds: number[] | null = null) {
        return this.db.targets.filter((t) => t.period === period && (!userIds || userIds.includes(t.user_id))).reduce((s, t) => s + t.amount, 0);
    }
    pipeline(userIds: number[] | null = null) {
        return OPEN_STAGES.map((stage) => {
            const rows = this.db.deals.filter((d) => d.stage === stage && (!userIds || userIds.includes(d.owner_id)));
            const amount = rows.reduce((s, d) => s + d.amount, 0);
            return {
                stage,
                label: STAGE_LABEL[stage],
                probability: STAGE_PROBABILITY[stage],
                count: rows.length,
                amount,
                weighted: Math.floor((amount * STAGE_PROBABILITY[stage]) / 100),
            };
        });
    }
    winRate(from: string, to: string, userIds: number[] | null = null) {
        const won = this.closed('won', from, to, userIds);
        const lost = this.closed('lost', from, to, userIds).length;
        const cycle = won.length ? won.reduce((s, d) => s + dateDiff(d.closed_at!, d.created_at), 0) / won.length : null;
        return {
            won: won.length,
            lost,
            rate: won.length + lost > 0 ? Math.round((won.length * 1000) / (won.length + lost)) / 10 : null,
            avg_cycle_days: cycle !== null ? Math.round(cycle * 10) / 10 : null,
        };
    }
    lostReasons(from: string, to: string, userIds: number[] | null = null) {
        const map = new Map<string, { reason: string; count: number; amount: number }>();
        for (const d of this.closed('lost', from, to, userIds)) {
            const r = map.get(d.lost_reason ?? '') ?? { reason: d.lost_reason ?? '', count: 0, amount: 0 };
            r.count++;
            r.amount += d.amount;
            map.set(r.reason, r);
        }
        return [...map.values()].sort((a, b) => b.count - a.count);
    }
    monthly(untilDate: string, months = 6, userIds: number[] | null = null) {
        return Array.from({ length: months }, (_, i) => {
            const period = shiftMonth(untilDate.slice(0, 7), i - months + 1);
            return { period, won: this.wonAmount(`${period}-01`, `${period}-${daysInMonth(period)}`, userIds), target: this.target(period, userIds) };
        });
    }
    leaderboard(date: string) {
        const period = date.slice(0, 7);
        const from = `${period}-01`;
        const to = `${period}-${daysInMonth(period)}`;
        return this.db.users
            .filter((u) => u.role === 'sales' && u.is_active)
            .sort((a, b) => a.name.localeCompare(b.name, 'id'))
            .map((u) => {
                const target = this.target(period, [u.id]);
                const won = this.closed('won', from, to, [u.id]);
                const value = won.reduce((s, d) => s + d.amount, 0);
                return {
                    id: u.id,
                    name: u.name,
                    target,
                    won: value,
                    won_count: won.length,
                    achievement: target > 0 ? Math.round((value * 1000) / target) / 10 : null,
                    open_amount: this.db.deals.filter((d) => d.owner_id === u.id && isOpenStage(d.stage)).reduce((s, d) => s + d.amount, 0),
                };
            })
            .sort((a, b) => b.won - a.won);
    }

    // ================================================================ Present
    presentDeal(d: DealRowDb) {
        return {
            id: d.id,
            number: d.number,
            title: d.title,
            stage: d.stage,
            stage_label: STAGE_LABEL[d.stage],
            amount: d.amount,
            weighted: Math.floor((d.amount * STAGE_PROBABILITY[d.stage]) / 100),
            expected_close_date: d.expected_close_date,
            is_stale: isOpenStage(d.stage) && !!d.expected_close_date && d.expected_close_date < todayWib(),
            customer: { id: d.customer_id, name: this.customer(d.customer_id).name },
            owner: { id: d.owner_id, name: this.user(d.owner_id).name },
            lock_version: d.lock_version,
            closed_at: d.closed_at ? new Date(d.closed_at).toISOString() : null,
            updated_at: new Date(d.updated_at).toISOString(),
        };
    }
    presentActivity(a: ActivityRowDb, viewer: UserRow) {
        const deal = a.deal_id ? this.deal(a.deal_id) : null;
        return {
            id: a.id,
            type: a.type,
            type_label: ACTIVITY_LABEL[a.type],
            subject: a.subject,
            notes: a.notes,
            due_at: new Date(a.due_at).toISOString(),
            done_at: a.done_at ? new Date(a.done_at).toISOString() : null,
            outcome: a.outcome,
            is_overdue: !a.done_at && a.due_at < Date.now(),
            customer: { id: a.customer_id, name: this.customer(a.customer_id).name },
            deal: deal ? { id: deal.id, number: deal.number, title: deal.title } : null,
            owner: { id: a.owner_id, name: this.user(a.owner_id).name },
            can_update: viewer.role === 'manager' || a.owner_id === viewer.id,
        };
    }
    presentQuotation(q: QuotationRowDb) {
        const deal = this.deal(q.deal_id);
        return {
            id: q.id,
            number: q.number,
            status: q.status,
            status_label: QUOTATION_LABEL[q.status],
            total: q.total,
            max_discount_percent: q.max_discount_percent,
            valid_until: q.valid_until,
            created_at: new Date(q.created_at).toISOString(),
            deal: { id: deal.id, number: deal.number, title: deal.title },
            customer: { id: deal.customer_id, name: this.customer(deal.customer_id).name },
            creator: this.user(q.created_by).name,
        };
    }
}

export interface Line {
    product_id: number;
    description: string | null;
    quantity: number;
    unit_price: number;
    discount_percent: number;
}
