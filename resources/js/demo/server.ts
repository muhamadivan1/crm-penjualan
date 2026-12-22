/**
 * "Backend" mode demo: menjawab request Inertia di dalam browser.
 *
 * Setiap handler di sini meniru satu controller Laravel (app/Http/Controllers)
 * dan menghasilkan props dengan bentuk yang SAMA, sehingga halaman Vue yang
 * dipakai di demo adalah halaman yang sama persis dengan aplikasi aslinya.
 */
import type { ActivityType, DealStage, QuotationStatus, Role } from '@/types';
import {
    ACTIVITY_LABEL,
    addDays,
    Crm,
    dateWib,
    DomainError,
    isOpenStage,
    type Line,
    OPEN_STAGES,
    parseLocal,
    QUOTATION_LABEL,
    QUOTATION_OPEN,
    ROLE_LABEL,
    shiftMonth,
    StaleError,
    STAGE_LABEL,
    STAGE_PROBABILITY,
    STAGES,
    todayWib,
} from './domain';
import type { ActivityRowDb, CustomerRow, DealRowDb, DemoDb, QuotationRowDb, UserRow } from './types';

export interface DemoRequest {
    method: string;
    path: string;
    query: URLSearchParams;
    data: Record<string, unknown>;
    files: Record<string, File[]>;
    partial: string[] | null;
}
type Props = Record<string, unknown>;
type Flash = { success?: string; error?: string };
type Result =
    | { page: string; props: Props }
    | { redirect: string; flash?: Flash }
    | { back: true; flash?: Flash }
    | { errors: Record<string, string> }
    | { status: number };

class Forbidden extends Error {}
class NotFound extends Error {}

const iso = (t: number | null | undefined) => (t ? new Date(t).toISOString() : null);
const str = (v: unknown) => (typeof v === 'string' ? v.trim() : v === null || v === undefined ? '' : String(v));
const nullable = (v: unknown) => str(v) || null;
const num = (v: unknown) => (v === null || v === undefined || v === '' ? null : Number(v));
const bool = (v: unknown) => v === true || v === 1 || v === '1' || v === 'true';
const byName = <T extends { name: string }>(a: T, b: T) => a.name.localeCompare(b.name, 'id');
const like = (hay: string | null | undefined, q: string) => (hay ?? '').toLowerCase().includes(q.toLowerCase());
const isEmail = (v: string) => /^\S+@\S+\.\S+$/.test(v);
const isDate = (v: string) => /^\d{4}-\d{2}-\d{2}$/.test(v) && !Number.isNaN(Date.parse(v));

export class DemoServer {
    crm: Crm;
    private flash: Flash = {};
    /** URL halaman terakhir (untuk "redirect back"). */
    lastPath = '/';

    constructor(public db: DemoDb) {
        this.crm = new Crm(db);
        this.crm.expireOverdue();
    }

    /** Ganti seluruh data (tombol "Reset" di bilah demo). */
    reset(db: DemoDb) {
        this.db = db;
        this.crm = new Crm(db);
        this.crm.expireOverdue();
        this.lastPath = '/';
    }

    // ================= Infrastruktur =================
    private me(): UserRow | undefined {
        return this.db.users.find((u) => u.id === this.db.sessionUserId && u.is_active);
    }
    private isManager() {
        return this.me()!.role === 'manager';
    }
    private only(...roles: Role[]): true {
        if (!roles.includes(this.me()!.role)) throw new Forbidden();
        return true;
    }
    private find<T extends { id: number }>(rows: T[], id: string | number): T {
        const row = rows.find((x) => x.id === Number(id));
        if (!row) throw new NotFound();
        return row;
    }
    private allow(ok: boolean) {
        if (!ok) throw new Forbidden();
    }

    shared(): Props {
        const u = this.me();
        const flash = { success: this.flash.success ?? null, error: this.flash.error ?? null };
        this.flash = {};
        return {
            app: { name: 'CRM Penjualan' },
            auth: { user: u ? { id: u.id, name: u.name, email: u.email, role: u.role, role_label: ROLE_LABEL[u.role], department: u.department } : null },
            unreadNotifications: u ? this.db.notifications.filter((n) => n.user_id === u.id && !n.read_at).length : 0,
            flash,
            errors: {},
        };
    }

    /** Proses satu request; hasilnya selalu halaman Inertia {component, props, path}. */
    handle(req: DemoRequest): { component: string; props: Props; path: string; status: number } {
        const guestOnly = req.path === '/login';
        if (!this.me() && !guestOnly) return this.render('/login');
        if (this.me() && guestOnly && req.method === 'GET') return this.render('/');

        let result: Result;
        try {
            // Request yang mengubah data dijalankan "dalam transaksi": gagal = tidak ada yang berubah
            result = req.method === 'GET' ? this.route(req) : this.crm.transaction(() => this.route(req));
        } catch (e) {
            if (e instanceof DomainError) result = { errors: { [e.field]: e.message } };
            else if (e instanceof StaleError) result = { back: true, flash: { error: e.message } };
            else if (e instanceof Forbidden) result = { status: 403 };
            else if (e instanceof NotFound) result = { status: 404 };
            else throw e;
        }

        if ('page' in result) {
            if (req.method === 'GET') this.lastPath = req.path + (req.query.toString() ? `?${req.query}` : '');
            const all = { ...this.shared(), ...result.props };
            const props = req.partial ? Object.fromEntries(Object.entries(all).filter(([k]) => req.partial!.includes(k) || k === 'errors')) : all;
            return { component: result.page, props, path: this.lastPath, status: 200 };
        }
        if ('errors' in result) {
            const page = this.render(this.lastPath);
            page.props.errors = result.errors;
            return page;
        }
        if ('status' in result) return { component: 'Error', props: { ...this.shared(), status: result.status }, path: req.path, status: result.status };
        if (result.flash) this.flash = result.flash;
        return this.render('redirect' in result ? result.redirect : this.lastPath);
    }

    private render(pathWithQuery: string) {
        const [path, qs] = pathWithQuery.split('?');
        return this.handle({ method: 'GET', path, query: new URLSearchParams(qs ?? ''), data: {}, files: {}, partial: null });
    }

    private route(r: DemoRequest): Result {
        const M = r.method;
        const is = (method: string, re: RegExp) => (M === method ? r.path.match(re) : null);
        let x: RegExpMatchArray | null;

        if (is('GET', /^\/login$/)) return { page: 'Auth/Login', props: {} };
        if (is('POST', /^\/login$/)) return this.login(r);
        if (is('POST', /^\/logout$/)) {
            this.db.sessionUserId = null;
            return { redirect: '/login' };
        }
        if (is('GET', /^\/$/)) return this.dashboard();

        // Pelanggan & kontak
        if (is('GET', /^\/customers$/)) return this.customers(r);
        if (is('GET', /^\/customers\/create$/)) return this.customerForm(null);
        if (is('POST', /^\/customers$/)) return this.customerSave(null, r);
        if ((x = is('GET', /^\/customers\/(\d+)$/))) return this.customerShow(x[1]);
        if ((x = is('GET', /^\/customers\/(\d+)\/edit$/))) return this.customerForm(x[1]);
        if ((x = is('PUT', /^\/customers\/(\d+)$/))) return this.customerSave(x[1], r);
        if ((x = is('POST', /^\/customers\/(\d+)\/contacts$/))) return this.contactSave(x[1], null, r);
        if ((x = is('PUT', /^\/contacts\/(\d+)$/))) return this.contactSave(null, x[1], r);
        if ((x = is('DELETE', /^\/contacts\/(\d+)$/))) return this.contactDelete(x[1]);

        // Deal
        if (is('GET', /^\/pipeline$/)) return this.board(r);
        if (is('GET', /^\/deals$/)) return this.deals(r);
        if (is('GET', /^\/deals\/create$/)) return this.dealForm(null, r);
        if (is('POST', /^\/deals$/)) return this.dealSave(null, r);
        if ((x = is('GET', /^\/deals\/(\d+)$/))) return this.dealShow(x[1]);
        if ((x = is('GET', /^\/deals\/(\d+)\/edit$/))) return this.dealForm(x[1], r);
        if ((x = is('PUT', /^\/deals\/(\d+)$/))) return this.dealSave(x[1], r);
        if ((x = is('POST', /^\/deals\/(\d+)\/stage$/))) return this.dealStage(x[1], r);
        if ((x = is('POST', /^\/deals\/(\d+)\/reopen$/))) return this.dealReopen(x[1]);
        if ((x = is('POST', /^\/deals\/(\d+)\/reassign$/))) return this.dealReassign(x[1], r);

        // Penawaran
        if (is('GET', /^\/quotations$/)) return this.quotations(r);
        if ((x = is('GET', /^\/deals\/(\d+)\/quotations\/create$/))) return this.quotationForm(x[1], null);
        if ((x = is('POST', /^\/deals\/(\d+)\/quotations$/))) return this.quotationSave(x[1], null, r);
        if ((x = is('GET', /^\/quotations\/(\d+)$/))) return this.quotationShow(x[1]);
        if ((x = is('GET', /^\/quotations\/(\d+)\/print$/))) return this.quotationPrint(x[1]);
        if ((x = is('GET', /^\/quotations\/(\d+)\/edit$/))) return this.quotationForm(null, x[1]);
        if ((x = is('PUT', /^\/quotations\/(\d+)$/))) return this.quotationSave(null, x[1], r);
        if ((x = is('POST', /^\/quotations\/(\d+)\/(submit|approve|return|send|accept|reject|cancel|duplicate)$/))) return this.quotationAction(x[1], x[2], r);

        // Aktivitas
        if (is('GET', /^\/activities$/)) return this.activities(r);
        if (is('POST', /^\/activities$/)) return this.activitySave(null, r);
        if ((x = is('PUT', /^\/activities\/(\d+)$/))) return this.activitySave(x[1], r);
        if ((x = is('POST', /^\/activities\/(\d+)\/complete$/))) return this.activityComplete(x[1], r);

        // Produk
        if (is('GET', /^\/products$/)) return this.products(r);
        if (is('POST', /^\/products$/)) return this.only('manager') && this.productSave(null, r);
        if ((x = is('PUT', /^\/products\/(\d+)$/))) return this.only('manager') && this.productSave(x[1], r);

        // Notifikasi & profil
        if (is('GET', /^\/notifications$/)) return this.notifications(r);
        if (is('POST', /^\/notifications\/read-all$/)) return this.readAll();
        if ((x = is('GET', /^\/notifications\/([\w-]+)$/))) return this.openNotification(x[1]);
        if (is('GET', /^\/profile$/)) return this.profile();
        if (is('PUT', /^\/profile\/password$/)) return this.password(r);

        // Khusus manajer
        if (is('GET', /^\/targets$/)) return this.only('manager') && this.targets(r);
        if (is('PUT', /^\/targets$/)) return this.only('manager') && this.targetSave(r);
        if (is('GET', /^\/reports$/)) return this.only('manager') && this.reports(r);
        if (is('GET', /^\/admin\/users$/)) return this.only('manager') && this.users(r);
        if (is('POST', /^\/admin\/users$/)) return this.only('manager') && this.userSave(null, r);
        if ((x = is('PUT', /^\/admin\/users\/(\d+)$/))) return this.only('manager') && this.userSave(Number(x[1]), r);
        return { status: 404 };
    }

    /** Bentuk paginator Laravel: {data, links, current_page, last_page, total, from, to}. */
    private paginate<T>(rows: T[], r: DemoRequest, perPage: number, path: string) {
        const page = Math.max(1, Number(r.query.get('page') ?? 1));
        const last = Math.max(1, Math.ceil(rows.length / perPage));
        const data = rows.slice((page - 1) * perPage, page * perPage);
        const q = (p: number) => {
            const s = new URLSearchParams(r.query);
            s.set('page', String(p));
            return `${path}?${s}`;
        };
        const pages = Array.from({ length: last }, (_, i) => i + 1).filter((p) => p === 1 || p === last || Math.abs(p - page) <= 2);
        const links = [
            { url: page > 1 ? q(page - 1) : null, label: '&laquo; Sebelumnya', active: false },
            ...pages.map((p) => ({ url: q(p), label: String(p), active: p === page })),
            { url: page < last ? q(page + 1) : null, label: 'Berikutnya &raquo;', active: false },
        ];
        const from = rows.length ? (page - 1) * perPage + 1 : null;
        const to = rows.length ? Math.min(page * perPage, rows.length) : null;
        return { data, links, current_page: page, last_page: last, total: rows.length, from, to };
    }

    // ================= Pilihan dropdown (app/Support/Options.php) =================
    private optStages(openOnly = false) {
        return (openOnly ? OPEN_STAGES : STAGES).map((s) => ({ value: s, label: STAGE_LABEL[s], probability: STAGE_PROBABILITY[s] }));
    }
    private optActivityTypes() {
        return (Object.keys(ACTIVITY_LABEL) as ActivityType[]).map((value) => ({ value, label: ACTIVITY_LABEL[value] }));
    }
    private optOwners() {
        return this.db.users
            .filter((u) => u.is_active)
            .sort(byName)
            .map((u) => ({ id: u.id, name: u.name, role: u.role }));
    }
    private optCustomers() {
        return this.db.customers
            .filter((c) => c.is_active)
            .sort(byName)
            .map((c) => ({
                id: c.id,
                code: c.code,
                name: c.name,
                owner_id: c.owner_id,
                contacts: this.contactsOf(c.id).map((k) => ({ id: k.id, name: k.name, position: k.position })),
            }));
    }
    private optProducts() {
        return this.db.products
            .filter((p) => p.is_active)
            .sort(byName)
            .map(({ id, sku, name, unit, price }) => ({ id, sku, name, unit, price }));
    }
    private quotationRules(taxRate?: number) {
        const c = this.db.config;
        return {
            tax_rate: taxRate ?? c.tax_rate,
            approval_threshold: c.discount_approval_threshold,
            max_discount: c.max_discount_percent,
            max_lines: c.max_quotation_lines,
        };
    }
    private contactsOf(customerId: number) {
        return this.db.contacts
            .filter((k) => k.customer_id === customerId)
            .sort((a, b) => Number(b.is_primary) - Number(a.is_primary) || a.name.localeCompare(b.name, 'id'));
    }
    private visibleDeals() {
        const u = this.me()!;
        return this.db.deals.filter((d) => this.crm.canView(u, d));
    }
    private searchDeal(d: DealRowDb, q: string) {
        return !q || like(d.title, q) || like(d.number, q) || like(this.crm.customer(d.customer_id).name, q);
    }

    // ================= Auth & profil =================
    private login(r: DemoRequest): Result {
        const email = str(r.data.email).toLowerCase();
        const u = this.db.users.find((x) => x.email.toLowerCase() === email);
        const errors: Record<string, string> = {};
        if (!email) errors.email = 'Email wajib diisi.';
        if (!r.data.password) errors.password = 'Password wajib diisi.';
        if (Object.keys(errors).length) return { errors };
        if (!u || !u.is_active || u.password !== r.data.password) return { errors: { email: 'Email atau password salah.' } };
        this.db.sessionUserId = u.id;
        return { redirect: '/' };
    }
    private profile(): Result {
        const u = this.me()!;
        return {
            page: 'Profile/Edit',
            props: { profile: { name: u.name, email: u.email, department: u.department, phone: u.phone, role: ROLE_LABEL[u.role] } },
        };
    }
    private password(r: DemoRequest): Result {
        const u = this.me()!;
        const pw = str(r.data.password);
        if (r.data.current_password !== u.password) return { errors: { current_password: 'Password saat ini salah.' } };
        if (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw)) return { errors: { password: 'Password minimal 8 karakter, berisi huruf dan angka.' } };
        if (pw !== r.data.password_confirmation) return { errors: { password: 'Konfirmasi password tidak cocok.' } };
        u.password = pw;
        return { back: true, flash: { success: 'Password berhasil diganti.' } };
    }

    // ================= Dashboard (DashboardController) =================
    private dashboard(): Result {
        const u = this.me()!;
        const scope = u.role === 'manager' ? null : [u.id];
        const today = todayWib();
        const period = today.slice(0, 7);
        const pipeline = this.crm.pipeline(scope);
        const target = this.crm.target(period, scope);
        const won = this.crm.wonAmount(`${period}-01`, `${period}-31`, scope);
        const endOfToday = Date.parse(`${today}T23:59:59+07:00`);
        const lastDay = `${shiftMonth(period, 1)}-01`;

        const agenda = this.db.activities
            .filter((a) => (!scope || a.owner_id === u.id) && !a.done_at && a.due_at <= endOfToday)
            .sort((a, b) => a.due_at - b.due_at)
            .slice(0, 8);
        const closing = this.visibleDeals()
            .filter((d) => isOpenStage(d.stage) && d.expected_close_date && d.expected_close_date < lastDay)
            .sort((a, b) => a.expected_close_date!.localeCompare(b.expected_close_date!))
            .slice(0, 6);

        return {
            page: 'Dashboard',
            props: {
                summary: {
                    period,
                    target,
                    won,
                    achievement: target > 0 ? Math.round((won * 1000) / target) / 10 : null,
                    open_count: pipeline.reduce((s, p) => s + p.count, 0),
                    open_amount: pipeline.reduce((s, p) => s + p.amount, 0),
                    weighted: pipeline.reduce((s, p) => s + p.weighted, 0),
                    overdue_activities: this.db.activities.filter((a) => (!scope || a.owner_id === u.id) && !a.done_at && a.due_at < Date.now()).length,
                },
                pipeline,
                monthly: this.crm.monthly(today, 6, scope),
                win_rate: this.crm.winRate(addDays(today, -89), today, scope),
                agenda: agenda.map((a) => this.crm.presentActivity(a, u)),
                closing: closing.map((d) => this.crm.presentDeal(d)),
                activity_types: this.optActivityTypes(),
                leaderboard: u.role === 'manager' ? this.crm.leaderboard(today) : null,
                approvals:
                    u.role === 'manager'
                        ? this.db.quotations
                              .filter((q) => q.status === 'pending_approval')
                              .sort((a, b) => (a.submitted_at ?? 0) - (b.submitted_at ?? 0))
                              .slice(0, 5)
                              .map((q) => ({ ...this.crm.presentQuotation(q), can_approve: q.created_by !== u.id }))
                        : null,
            },
        };
    }

    // ================= Pelanggan (CustomerController, ContactController) =================
    private customers(r: DemoRequest): Result {
        const u = this.me()!;
        const q = str(r.query.get('q'));
        const mine = bool(r.query.get('mine'));
        const industry = str(r.query.get('industry'));
        const rows = this.db.customers
            .filter(
                (c) =>
                    (!q || like(c.name, q) || like(c.code, q) || like(c.city, q)) && (!mine || c.owner_id === u.id) && (!industry || c.industry === industry),
            )
            .sort(byName)
            .map((c) => {
                const open = this.db.deals.filter((d) => d.customer_id === c.id && isOpenStage(d.stage));
                return {
                    id: c.id,
                    code: c.code,
                    name: c.name,
                    industry: c.industry,
                    city: c.city,
                    phone: c.phone,
                    is_active: c.is_active,
                    owner: this.crm.user(c.owner_id).name,
                    open_deals: open.length,
                    open_amount: open.reduce((s, d) => s + d.amount, 0),
                };
            });
        return {
            page: 'Customers/Index',
            props: {
                customers: this.paginate(rows, r, 15, '/customers'),
                filters: { q, mine, industry: industry || null },
                industries: this.db.config.industries,
            },
        };
    }
    private canUpdateCustomer(c: CustomerRow) {
        return this.isManager() || c.owner_id === this.me()!.id;
    }
    private customerShow(id: string): Result {
        const u = this.me()!;
        const c = this.find(this.db.customers, id);
        const deals = this.db.deals.filter((d) => d.customer_id === c.id).sort((a, b) => b.id - a.id);
        const visible = deals.filter((d) => this.crm.canView(u, d));
        const activities = this.db.activities
            .filter((a) => a.customer_id === c.id)
            .sort((a, b) => Number(!!a.done_at) - Number(!!b.done_at) || b.due_at - a.due_at)
            .slice(0, 15);
        return {
            page: 'Customers/Show',
            props: {
                customer: { ...c, owner: { id: c.owner_id, name: this.crm.user(c.owner_id).name }, created_at: iso(c.created_at) },
                contacts: this.contactsOf(c.id).map(({ id, name, position, phone, email, is_primary }) => ({ id, name, position, phone, email, is_primary })),
                deals: visible.map((d) => this.crm.presentDeal(d)),
                hidden_deals: deals.length - visible.length,
                activities: activities.map((a) => this.crm.presentActivity(a, u)),
                can: { update: this.canUpdateCustomer(c) },
                activity_types: this.optActivityTypes(),
            },
        };
    }
    private customerForm(id: string | null): Result {
        const c = id ? this.find(this.db.customers, id) : null;
        if (c) this.allow(this.canUpdateCustomer(c));
        return {
            page: 'Customers/Form',
            props: {
                customer: c
                    ? {
                          id: c.id,
                          code: c.code,
                          name: c.name,
                          industry: c.industry,
                          city: c.city,
                          address: c.address,
                          phone: c.phone,
                          email: c.email,
                          website: c.website,
                          owner_id: c.owner_id,
                          is_active: c.is_active,
                      }
                    : null,
                owners: this.optOwners(),
                industries: this.db.config.industries,
            },
        };
    }
    private customerSave(id: string | null, r: DemoRequest): Result {
        const c = id ? this.find(this.db.customers, id) : null;
        if (c) this.allow(this.canUpdateCustomer(c));
        const d = r.data;
        const name = str(d.name);
        const errors: Record<string, string> = {};
        if (name.length < 2) errors.name = 'Nama perusahaan minimal 2 karakter.';
        else if (this.db.customers.some((x) => x.name.toLowerCase() === name.toLowerCase() && x.id !== c?.id))
            errors.name = 'Pelanggan dengan nama ini sudah terdaftar. Cari dulu di daftar pelanggan agar tidak dobel.';
        if (str(d.email) && !isEmail(str(d.email))) errors.email = 'Email harus berupa alamat email yang valid.';
        if (Object.keys(errors).length) return { errors };
        const fields = {
            name,
            industry: nullable(d.industry),
            city: nullable(d.city),
            address: nullable(d.address),
            phone: nullable(d.phone),
            email: nullable(d.email),
            website: nullable(d.website),
        };
        const owner = this.isManager() && num(d.owner_id) ? Number(d.owner_id) : null;
        if (c) {
            Object.assign(c, fields, { is_active: d.is_active === undefined ? c.is_active : bool(d.is_active) }, owner ? { owner_id: owner } : {});
            return { redirect: `/customers/${c.id}`, flash: { success: 'Data pelanggan diperbarui.' } };
        }
        const last = this.db.customers
            .map((x) => x.code)
            .sort()
            .at(-1);
        const code = `CUS-${String(last ? Number(last.slice(4)) + 1 : 1).padStart(4, '0')}`;
        const id2 = this.db.seq++;
        this.db.customers.push({ id: id2, code, ...fields, owner_id: owner ?? this.me()!.id, is_active: true, created_at: Date.now() });
        return { redirect: `/customers/${id2}`, flash: { success: `Pelanggan ${code} ditambahkan.` } };
    }
    private contactSave(customerId: string | null, contactId: string | null, r: DemoRequest): Result {
        const existing = contactId ? this.find(this.db.contacts, contactId) : null;
        const c = this.find(this.db.customers, existing?.customer_id ?? customerId!);
        this.allow(this.canUpdateCustomer(c));
        const d = r.data;
        if (str(d.name).length < 2) return { errors: { name: 'Nama minimal 2 karakter.' } };
        if (str(d.email) && !isEmail(str(d.email))) return { errors: { email: 'Email harus berupa alamat email yang valid.' } };
        const fields = { name: str(d.name), position: nullable(d.position), phone: nullable(d.phone), email: nullable(d.email) };
        let contact = existing;
        if (contact) Object.assign(contact, fields, { is_primary: bool(d.is_primary) });
        else {
            contact = {
                id: this.db.seq++,
                customer_id: c.id,
                ...fields,
                is_primary: bool(d.is_primary) || !this.db.contacts.some((k) => k.customer_id === c.id),
            };
            this.db.contacts.push(contact);
        }
        if (contact.is_primary) this.db.contacts.filter((k) => k.customer_id === c.id && k.id !== contact.id).forEach((k) => (k.is_primary = false));
        return { back: true, flash: { success: existing ? 'Kontak diperbarui.' : 'Kontak ditambahkan.' } };
    }
    private contactDelete(id: string): Result {
        const k = this.find(this.db.contacts, id);
        this.allow(this.canUpdateCustomer(this.crm.customer(k.customer_id)));
        this.db.contacts = this.db.contacts.filter((x) => x.id !== k.id);
        this.db.deals.filter((d) => d.contact_id === k.id).forEach((d) => (d.contact_id = null));
        return { back: true, flash: { success: 'Kontak dihapus.' } };
    }

    // ================= Deal (DealController) =================
    private board(r: DemoRequest): Result {
        const owner = this.isManager() ? num(r.query.get('owner')) : null;
        const q = str(r.query.get('q'));
        const deals = this.visibleDeals()
            .filter((d) => isOpenStage(d.stage) && (!owner || d.owner_id === owner) && this.searchDeal(d, q))
            .sort((a, b) => (a.expected_close_date ?? '9999').localeCompare(b.expected_close_date ?? '9999') || a.id - b.id);
        const columns = OPEN_STAGES.map((stage) => {
            const rows = deals.filter((d) => d.stage === stage);
            return {
                stage,
                label: STAGE_LABEL[stage],
                probability: STAGE_PROBABILITY[stage],
                amount: rows.reduce((s, d) => s + d.amount, 0),
                deals: rows.map((d) => this.crm.presentDeal(d)),
            };
        });
        return {
            page: 'Deals/Board',
            props: { columns, filters: { owner, q }, owners: this.isManager() ? this.optOwners() : [], lost_reasons: this.db.config.lost_reasons },
        };
    }
    private deals(r: DemoRequest): Result {
        const stage = str(r.query.get('stage')) || 'open';
        const owner = this.isManager() ? num(r.query.get('owner')) : null;
        const q = str(r.query.get('q'));
        const rows = this.visibleDeals()
            .filter(
                (d) =>
                    (stage === 'open' ? isOpenStage(d.stage) : STAGES.includes(stage as DealStage) ? d.stage === stage : true) &&
                    (!owner || d.owner_id === owner) &&
                    this.searchDeal(d, q),
            )
            .sort((a, b) => b.updated_at - a.updated_at)
            .map((d) => this.crm.presentDeal(d));
        return {
            page: 'Deals/Index',
            props: {
                deals: this.paginate(rows, r, 20, '/deals'),
                filters: { stage, owner, q },
                stages: this.optStages(),
                owners: this.isManager() ? this.optOwners() : [],
            },
        };
    }
    private dealForm(id: string | null, r: DemoRequest): Result {
        const d = id ? this.find(this.db.deals, id) : null;
        if (d) this.allow(this.crm.canUpdate(this.me()!, d));
        return {
            page: 'Deals/Form',
            props: {
                deal: d
                    ? {
                          id: d.id,
                          number: d.number,
                          title: d.title,
                          customer_id: d.customer_id,
                          contact_id: d.contact_id,
                          amount: d.amount,
                          source: d.source,
                          expected_close_date: d.expected_close_date,
                      }
                    : null,
                preset_customer: d ? null : num(r.query.get('customer')),
                customers: this.optCustomers(),
                owners: this.isManager() ? this.optOwners() : [],
                stages: this.optStages(true),
                sources: this.db.config.sources,
            },
        };
    }
    private dealSave(id: string | null, r: DemoRequest): Result {
        const u = this.me()!;
        const existing = id ? this.find(this.db.deals, id) : null;
        if (existing) this.allow(this.crm.canUpdate(u, existing));
        const d = r.data;
        const errors: Record<string, string> = {};
        const title = str(d.title);
        const amount = num(d.amount);
        const customerId = existing?.customer_id ?? num(d.customer_id);
        if (title.length < 3) errors.title = 'Judul deal minimal 3 karakter.';
        if (!existing && !this.db.customers.some((c) => c.id === customerId && c.is_active)) errors.customer_id = 'Pelanggan wajib dipilih.';
        if (amount === null || !Number.isInteger(amount) || amount < 0) errors.amount = 'Estimasi nilai wajib diisi dan berupa bilangan bulat.';
        const contactId = num(d.contact_id);
        if (contactId && !this.db.contacts.some((k) => k.id === contactId && k.customer_id === customerId))
            errors.contact_id = 'Kontak tidak terdaftar pada pelanggan ini.';
        const close = str(d.expected_close_date);
        if (close && !isDate(close)) errors.expected_close_date = 'Perkiraan closing bukan tanggal yang valid.';
        if (!existing && u.role === 'manager' && !num(d.owner_id)) errors.owner_id = 'Pemilik deal wajib dipilih.';
        if (!existing && u.role !== 'manager' && d.owner_id) errors.owner_id = 'Pemilik deal tidak boleh diisi.';
        if (Object.keys(errors).length) return { errors };

        const fields = { title, contact_id: contactId, amount: amount!, expected_close_date: close || null, source: nullable(d.source) };
        if (existing) {
            Object.assign(existing, fields, { updated_at: Date.now() });
            return { redirect: `/deals/${existing.id}`, flash: { success: 'Deal diperbarui.' } };
        }
        const stage = (str(d.stage) || 'prospecting') as DealStage;
        const deal = this.crm.createDeal({ ...fields, customer_id: customerId!, owner_id: num(d.owner_id) ?? u.id, stage }, u);
        return { redirect: `/deals/${deal.id}`, flash: { success: `Deal ${deal.number} dibuat.` } };
    }
    private dealShow(id: string): Result {
        const u = this.me()!;
        const d = this.find(this.db.deals, id);
        this.allow(this.crm.canView(u, d));
        const contact = d.contact_id ? this.db.contacts.find((k) => k.id === d.contact_id) : null;
        const activities = this.db.activities
            .filter((a) => a.deal_id === d.id)
            .sort((a, b) => Number(!!a.done_at) - Number(!!b.done_at) || a.due_at - b.due_at);
        return {
            page: 'Deals/Show',
            props: {
                deal: {
                    ...this.crm.presentDeal(d),
                    source: d.source,
                    lost_reason: d.lost_reason,
                    lost_note: d.lost_note,
                    probability: STAGE_PROBABILITY[d.stage],
                    contact: contact ? { id: contact.id, name: contact.name, position: contact.position, phone: contact.phone, email: contact.email } : null,
                    won_quotation_id: d.won_quotation_id,
                    created_at: iso(d.created_at),
                },
                histories: this.db.histories
                    .filter((h) => h.deal_id === d.id)
                    .sort((a, b) => a.id - b.id)
                    .map((h) => ({
                        id: h.id,
                        from: h.from_stage ? STAGE_LABEL[h.from_stage] : null,
                        to: STAGE_LABEL[h.to_stage],
                        to_stage: h.to_stage,
                        amount: h.amount,
                        user: this.crm.user(h.user_id).name,
                        note: h.note,
                        created_at: iso(h.created_at),
                    })),
                quotations: this.crm.quotationsOf(d.id).map((q) => ({
                    id: q.id,
                    number: q.number,
                    status: q.status,
                    status_label: QUOTATION_LABEL[q.status],
                    total: q.total,
                    valid_until: q.valid_until,
                    creator: this.crm.user(q.created_by).name,
                })),
                activities: activities.map((a) => this.crm.presentActivity(a, u)),
                can: {
                    update: this.crm.canUpdate(u, d),
                    reassign: u.role === 'manager' && isOpenStage(d.stage),
                    reopen: u.role === 'manager' && d.stage === 'lost',
                },
                stages: this.optStages(),
                lost_reasons: this.db.config.lost_reasons,
                owners: u.role === 'manager' ? this.optOwners() : [],
                activity_types: this.optActivityTypes(),
            },
        };
    }
    private dealStage(id: string, r: DemoRequest): Result {
        const u = this.me()!;
        const d = this.find(this.db.deals, id);
        this.allow(this.crm.canUpdate(u, d));
        const to = str(r.data.stage) as DealStage;
        if (!STAGES.includes(to)) return { errors: { stage: 'Tahap tidak valid.' } };
        this.crm.moveStage(d, to, Number(r.data.lock_version), u, nullable(r.data.lost_reason), nullable(r.data.note));
        return { back: true, flash: { success: to === 'lost' ? `Deal ${d.number} ditandai kalah.` : `Deal ${d.number} dipindah ke ${STAGE_LABEL[to]}.` } };
    }
    private dealReopen(id: string): Result {
        const d = this.find(this.db.deals, id);
        this.allow(this.isManager() && d.stage === 'lost');
        this.crm.reopen(d, this.me()!);
        return { back: true, flash: { success: 'Deal dibuka kembali di tahap Kualifikasi.' } };
    }
    private dealReassign(id: string, r: DemoRequest): Result {
        const d = this.find(this.db.deals, id);
        this.allow(this.isManager() && isOpenStage(d.stage));
        const owner = this.db.users.find((x) => x.id === num(r.data.owner_id));
        if (!owner) return { errors: { owner_id: 'Pengguna tidak ditemukan.' } };
        this.crm.reassign(d, owner, this.me()!);
        return { back: true, flash: { success: `Deal dipindahkan ke ${owner.name}.` } };
    }

    // ================= Penawaran (QuotationController) =================
    private canViewQuotation(q: QuotationRowDb) {
        return this.crm.canView(this.me()!, this.crm.deal(q.deal_id));
    }
    private canUpdateQuotation(q: QuotationRowDb) {
        return this.crm.canUpdate(this.me()!, this.crm.deal(q.deal_id));
    }
    private quotations(r: DemoRequest): Result {
        const status = str(r.query.get('status'));
        const q = str(r.query.get('q'));
        const rows = this.db.quotations
            .filter((x) => this.canViewQuotation(x) && (!status || x.status === status))
            .filter((x) => !q || like(x.number, q) || like(this.crm.customer(this.crm.deal(x.deal_id).customer_id).name, q))
            .sort((a, b) => b.id - a.id)
            .map((x) => this.crm.presentQuotation(x));
        return {
            page: 'Quotations/Index',
            props: {
                quotations: this.paginate(rows, r, 20, '/quotations'),
                filters: { status: status || null, q },
                statuses: (Object.keys(QUOTATION_LABEL) as QuotationStatus[]).map((value) => ({ value, label: QUOTATION_LABEL[value] })),
            },
        };
    }
    private dealHeader(d: DealRowDb) {
        return { id: d.id, number: d.number, title: d.title, customer: this.crm.customer(d.customer_id).name };
    }
    private quotationForm(dealId: string | null, quotationId: string | null): Result {
        const q = quotationId ? this.find(this.db.quotations, quotationId) : null;
        const deal = q ? this.crm.deal(q.deal_id) : this.find(this.db.deals, dealId!);
        this.allow(this.crm.canUpdate(this.me()!, deal) && (!q || q.status === 'draft'));
        return {
            page: 'Quotations/Form',
            props: {
                quotation: q
                    ? {
                          id: q.id,
                          number: q.number,
                          valid_until: q.valid_until,
                          notes: q.notes,
                          review_note: q.review_note,
                          items: this.db.quotation_items
                              .filter((i) => i.quotation_id === q.id)
                              .map(({ product_id, description, quantity, unit_price, discount_percent }) => ({
                                  product_id,
                                  description,
                                  quantity,
                                  unit_price,
                                  discount_percent,
                              })),
                      }
                    : null,
                deal: this.dealHeader(deal),
                default_valid_until: q?.valid_until ?? addDays(todayWib(), this.db.config.quotation_valid_days),
                products: this.optProducts(),
                rules: this.quotationRules(q?.tax_rate),
            },
        };
    }
    /** Validasi QuotationRequest. */
    private parseLines(r: DemoRequest): { lines: Line[]; errors: Record<string, string> } {
        const c = this.db.config;
        const errors: Record<string, string> = {};
        const raw = (Array.isArray(r.data.items) ? r.data.items : []) as Record<string, unknown>[];
        if (!raw.length) errors.items = 'Produk wajib diisi.';
        if (raw.length > c.max_quotation_lines) errors.items = `Produk maksimal ${c.max_quotation_lines} baris.`;
        const seen = new Set<number>();
        const lines = raw.map((l, i) => {
            const product_id = num(l.product_id);
            const quantity = num(l.quantity);
            const unit_price = num(l.unit_price);
            const discount = num(l.discount_percent);
            if (!product_id || !this.db.products.some((p) => p.id === product_id && p.is_active)) errors[`items.${i}.product_id`] = 'Produk wajib dipilih.';
            else if (seen.has(product_id)) errors[`items.${i}.product_id`] = 'Produk yang sama tidak boleh muncul dua kali. Gabungkan jumlahnya.';
            if (product_id) seen.add(product_id);
            if (quantity === null || !Number.isInteger(quantity) || quantity < 1) errors[`items.${i}.quantity`] = 'Jumlah minimal 1.';
            if (unit_price === null || !Number.isInteger(unit_price) || unit_price < 0) errors[`items.${i}.unit_price`] = 'Harga wajib diisi (rupiah utuh).';
            if (discount === null || discount < 0 || discount > c.max_discount_percent)
                errors[`items.${i}.discount_percent`] = `Diskon harus antara 0 dan ${c.max_discount_percent}.`;
            return {
                product_id: product_id ?? 0,
                description: nullable(l.description),
                quantity: quantity ?? 0,
                unit_price: unit_price ?? 0,
                discount_percent: discount ?? 0,
            };
        });
        const valid = str(r.data.valid_until);
        if (!isDate(valid)) errors.valid_until = 'Berlaku sampai wajib diisi.';
        else if (valid < todayWib()) errors.valid_until = 'Berlaku sampai harus tanggal hari ini atau sesudahnya.';
        return { lines, errors };
    }
    private savedMessage(q: QuotationRowDb) {
        if (q.status === 'pending_approval') return `${q.number} diajukan dan menunggu persetujuan manajer karena diskonnya melebihi batas.`;
        if (q.status === 'approved') return `${q.number} siap dikirim ke pelanggan.`;
        return `${q.number} disimpan sebagai draf.`;
    }
    private quotationSave(dealId: string | null, quotationId: string | null, r: DemoRequest): Result {
        const u = this.me()!;
        const existing = quotationId ? this.find(this.db.quotations, quotationId) : null;
        const deal = existing ? this.crm.deal(existing.deal_id) : this.find(this.db.deals, dealId!);
        this.allow(this.crm.canUpdate(u, deal));
        const { lines, errors } = this.parseLines(r);
        if (Object.keys(errors).length) return { errors };
        const data = { valid_until: str(r.data.valid_until), notes: nullable(r.data.notes) };
        let q = existing;
        if (q) this.crm.updateQuotation(q, lines, data);
        else q = this.crm.createQuotation(deal, lines, data, u);
        if (bool(r.data.and_submit)) this.crm.submit(q, u);
        return { redirect: `/quotations/${q.id}`, flash: { success: this.savedMessage(q) } };
    }
    private quotationShow(id: string): Result {
        const u = this.me()!;
        const q = this.find(this.db.quotations, id);
        this.allow(this.canViewQuotation(q));
        const deal = this.crm.deal(q.deal_id);
        const c = this.crm.customer(deal.customer_id);
        const contact = deal.contact_id ? this.db.contacts.find((k) => k.id === deal.contact_id) : null;
        const canUpdate = this.canUpdateQuotation(q);
        const open = QUOTATION_OPEN.includes(q.status);
        return {
            page: 'Quotations/Show',
            props: {
                quotation: {
                    id: q.id,
                    number: q.number,
                    subtotal: q.subtotal,
                    discount_total: q.discount_total,
                    tax_rate: q.tax_rate,
                    tax_amount: q.tax_amount,
                    total: q.total,
                    max_discount_percent: q.max_discount_percent,
                    notes: q.notes,
                    review_note: q.review_note,
                    status: q.status,
                    status_label: QUOTATION_LABEL[q.status],
                    valid_until: q.valid_until,
                    is_expired: open && q.valid_until < todayWib(),
                    needs_approval: this.crm.needsApproval(q),
                    creator: this.crm.user(q.created_by).name,
                    approver: q.approved_by ? this.crm.user(q.approved_by).name : null,
                    created_at: iso(q.created_at),
                    submitted_at: iso(q.submitted_at),
                    approved_at: iso(q.approved_at),
                    sent_at: iso(q.sent_at),
                    decided_at: iso(q.decided_at),
                    items: this.itemsOf(q),
                },
                deal: { ...this.dealHeader(deal), owner: this.crm.user(deal.owner_id).name },
                customer: { id: c.id, name: c.name, address: c.address, city: c.city, phone: c.phone, email: c.email },
                contact: contact ? { name: contact.name, position: contact.position, phone: contact.phone, email: contact.email } : null,
                can: {
                    edit: canUpdate && q.status === 'draft',
                    submit: canUpdate && q.status === 'draft',
                    approve: u.role === 'manager' && q.status === 'pending_approval' && q.created_by !== u.id,
                    send: canUpdate && q.status === 'approved',
                    decide: canUpdate && q.status === 'sent',
                    cancel: canUpdate && open,
                    duplicate: canUpdate && !open,
                },
                threshold: this.db.config.discount_approval_threshold,
            },
        };
    }
    private itemsOf(q: QuotationRowDb) {
        return this.db.quotation_items
            .filter((i) => i.quotation_id === q.id)
            .sort((a, b) => a.id - b.id)
            .map((i) => {
                const p = this.db.products.find((x) => x.id === i.product_id)!;
                return {
                    id: i.id,
                    sku: p.sku,
                    description: i.description ?? p.name,
                    unit: p.unit,
                    quantity: i.quantity,
                    unit_price: i.unit_price,
                    discount_percent: i.discount_percent,
                    line_total: i.line_total,
                };
            });
    }
    private quotationPrint(id: string): Result {
        const q = this.find(this.db.quotations, id);
        this.allow(this.canViewQuotation(q));
        const deal = this.crm.deal(q.deal_id);
        const c = this.crm.customer(deal.customer_id);
        const contact = deal.contact_id ? this.db.contacts.find((k) => k.id === deal.contact_id) : null;
        const sales = this.crm.user(deal.owner_id);
        return {
            page: 'Quotations/Print',
            props: {
                quotation: {
                    id: q.id,
                    number: q.number,
                    subtotal: q.subtotal,
                    discount_total: q.discount_total,
                    tax_rate: q.tax_rate,
                    tax_amount: q.tax_amount,
                    total: q.total,
                    notes: q.notes,
                    status: q.status,
                    valid_until: q.valid_until,
                    created_at: iso(q.created_at),
                    items: this.itemsOf(q),
                },
                deal: { number: deal.number, title: deal.title },
                customer: { name: c.name, address: c.address, city: c.city, phone: c.phone, email: c.email },
                contact: contact ? { name: contact.name, position: contact.position } : null,
                sales: { name: sales.name, email: sales.email, phone: sales.phone },
            },
        };
    }
    private quotationAction(id: string, action: string, r: DemoRequest): Result {
        const u = this.me()!;
        const q = this.find(this.db.quotations, id);
        const note = str(r.data.note);
        switch (action) {
            case 'approve':
            case 'return':
                this.allow(u.role === 'manager' && q.status === 'pending_approval' && q.created_by !== u.id);
                if (action === 'approve') {
                    this.crm.approve(q, u);
                    return { back: true, flash: { success: `${q.number} disetujui.` } };
                }
                if (note.length < 5) return { errors: { note: 'Catatan minimal 5 karakter.' } };
                this.crm.rejectDiscount(q, u, note);
                return { back: true, flash: { success: `${q.number} dikembalikan ke sales untuk direvisi.` } };
        }
        this.allow(this.canUpdateQuotation(q));
        switch (action) {
            case 'submit':
                this.crm.submit(q, u);
                return { back: true, flash: { success: this.savedMessage(q) } };
            case 'send':
                this.crm.markSent(q, u);
                return { back: true, flash: { success: `${q.number} ditandai terkirim ke pelanggan.` } };
            case 'accept':
                this.crm.accept(q, u);
                return { back: true, flash: { success: 'Selamat! Penawaran diterima dan deal ditandai menang.' } };
            case 'reject':
                if (note.length < 5) return { errors: { note: 'Alasan minimal 5 karakter.' } };
                this.crm.markRejected(q, note);
                return { back: true, flash: { success: `${q.number} ditandai ditolak pelanggan. Deal tetap terbuka.` } };
            case 'cancel':
                this.crm.cancel(q);
                return { back: true, flash: { success: `${q.number} dibatalkan.` } };
            default: {
                const copy = this.crm.duplicate(q, u);
                return {
                    redirect: `/quotations/${copy.id}/edit`,
                    flash: { success: `Revisi ${copy.number} dibuat dari ${q.number}. Silakan ubah lalu ajukan.` },
                };
            }
        }
    }

    // ================= Aktivitas (ActivityController) =================
    private activities(r: DemoRequest): Result {
        const u = this.me()!;
        const tabs = ['overdue', 'today', 'upcoming', 'done'] as const;
        const tab = (tabs as readonly string[]).includes(str(r.query.get('tab'))) ? (str(r.query.get('tab')) as (typeof tabs)[number]) : 'today';
        const owner = u.role === 'manager' ? (num(r.query.get('owner')) ?? u.id) : u.id;
        const today = todayWib();
        const start = Date.parse(`${today}T00:00:00+07:00`);
        const end = Date.parse(`${today}T23:59:59+07:00`);
        const base = this.db.activities.filter((a) => a.owner_id === owner);
        const scopes: Record<(typeof tabs)[number], (a: ActivityRowDb) => boolean> = {
            overdue: (a) => !a.done_at && a.due_at < start,
            today: (a) => !a.done_at && a.due_at >= start && a.due_at <= end,
            upcoming: (a) => !a.done_at && a.due_at > end,
            done: (a) => !!a.done_at,
        };
        const rows = base
            .filter(scopes[tab])
            .sort((a, b) => (tab === 'done' ? b.done_at! - a.done_at! : a.due_at - b.due_at))
            .map((a) => this.crm.presentActivity(a, u));
        return {
            page: 'Activities/Index',
            props: {
                activities: this.paginate(rows, r, 20, '/activities'),
                counts: { overdue: base.filter(scopes.overdue).length, today: base.filter(scopes.today).length, upcoming: base.filter(scopes.upcoming).length },
                filters: { tab, owner },
                owners: u.role === 'manager' ? this.optOwners() : [],
                activity_types: this.optActivityTypes(),
                customers: this.db.customers
                    .filter((c) => c.is_active)
                    .sort(byName)
                    .map((c) => ({ id: c.id, name: c.name })),
            },
        };
    }
    private activitySave(id: string | null, r: DemoRequest): Result {
        const u = this.me()!;
        const existing = id ? this.find(this.db.activities, id) : null;
        if (existing) this.allow(u.role === 'manager' || existing.owner_id === u.id);
        const d = r.data;
        const errors: Record<string, string> = {};
        const type = str(d.type) as ActivityType;
        if (!(type in ACTIVITY_LABEL)) errors.type = 'Jenis tidak valid.';
        if (str(d.subject).length < 3) errors.subject = 'Judul minimal 3 karakter.';
        const due = parseLocal(str(d.due_at));
        if (Number.isNaN(due)) errors.due_at = 'Jadwal wajib diisi.';
        const customerId = existing?.customer_id ?? num(d.customer_id);
        if (!existing && !this.db.customers.some((c) => c.id === customerId)) errors.customer_id = 'Pelanggan wajib dipilih.';
        const dealId = existing ? existing.deal_id : num(d.deal_id);
        if (!existing && dealId) {
            const deal = this.db.deals.find((x) => x.id === dealId);
            if (!deal || deal.customer_id !== customerId || !this.crm.canView(u, deal)) errors.deal_id = 'Deal tidak valid untuk pelanggan ini.';
        }
        if (Object.keys(errors).length) return { errors };
        const fields = { type, subject: str(d.subject), notes: nullable(d.notes), due_at: due };
        if (existing) Object.assign(existing, fields);
        else
            this.db.activities.push({
                id: this.db.seq++,
                customer_id: customerId!,
                deal_id: dealId,
                owner_id: u.id,
                ...fields,
                done_at: null,
                outcome: null,
                created_at: Date.now(),
            });
        return { back: true, flash: { success: existing ? 'Aktivitas diperbarui.' : 'Aktivitas dijadwalkan.' } };
    }
    private activityComplete(id: string, r: DemoRequest): Result {
        const u = this.me()!;
        const a = this.find(this.db.activities, id);
        this.allow(u.role === 'manager' || a.owner_id === u.id);
        if (a.done_at) return { back: true, flash: { error: 'Aktivitas ini sudah selesai.' } };
        const outcome = str(r.data.outcome);
        const nextSubject = str(r.data.next_subject);
        const nextDue = str(r.data.next_due_at);
        if (outcome.length < 3) return { errors: { outcome: 'Hasil minimal 3 karakter.' } };
        if (nextSubject && !nextDue) return { errors: { next_due_at: 'Jadwal follow-up wajib diisi bila judul follow-up diisi.' } };
        if (nextDue && !nextSubject) return { errors: { next_subject: 'Judul follow-up wajib diisi bila jadwal follow-up diisi.' } };
        if (nextDue && parseLocal(nextDue) <= Date.now()) return { errors: { next_due_at: 'Jadwal follow-up harus setelah sekarang.' } };
        Object.assign(a, { done_at: Date.now(), outcome });
        if (nextSubject) {
            this.db.activities.push({
                id: this.db.seq++,
                customer_id: a.customer_id,
                deal_id: a.deal_id,
                owner_id: u.role === 'manager' ? a.owner_id : u.id,
                type: (str(r.data.next_type) as ActivityType) || a.type,
                subject: nextSubject,
                notes: null,
                due_at: parseLocal(nextDue),
                done_at: null,
                outcome: null,
                created_at: Date.now(),
            });
        }
        return { back: true, flash: { success: nextSubject ? 'Aktivitas selesai, follow-up berikutnya dijadwalkan.' : 'Aktivitas selesai.' } };
    }

    // ================= Produk (ProductController) =================
    private products(r: DemoRequest): Result {
        const q = str(r.query.get('q'));
        const sold = (productId: number) =>
            this.db.quotation_items
                .filter((i) => i.product_id === productId && this.db.quotations.find((x) => x.id === i.quotation_id)?.status === 'accepted')
                .reduce((s, i) => s + i.quantity, 0);
        const rows = this.db.products
            .filter((p) => !q || like(p.name, q) || like(p.sku, q))
            .sort(byName)
            .map((p) => ({ ...p, sold_quantity: sold(p.id) }));
        return { page: 'Products/Index', props: { products: this.paginate(rows, r, 20, '/products'), filters: { q }, units: this.db.config.units } };
    }
    private productSave(id: string | null, r: DemoRequest): Result {
        const p = id ? this.find(this.db.products, id) : null;
        const d = r.data;
        const sku = str(d.sku).toUpperCase();
        const price = num(d.price);
        const errors: Record<string, string> = {};
        if (!/^[A-Z0-9-]+$/.test(sku)) errors.sku = 'SKU hanya boleh huruf besar, angka, dan tanda minus.';
        else if (this.db.products.some((x) => x.sku === sku && x.id !== p?.id)) errors.sku = 'SKU sudah digunakan.';
        if (str(d.name).length < 2) errors.name = 'Nama produk minimal 2 karakter.';
        if (!this.db.config.units.includes(str(d.unit))) errors.unit = 'Satuan tidak valid.';
        if (price === null || !Number.isInteger(price) || price < 0) errors.price = 'Harga wajib diisi (rupiah utuh).';
        if (Object.keys(errors).length) return { errors };
        const fields = {
            sku,
            name: str(d.name),
            unit: str(d.unit),
            price: price!,
            description: nullable(d.description),
            is_active: d.is_active === undefined ? true : bool(d.is_active),
        };
        if (p) Object.assign(p, fields);
        else this.db.products.push({ id: this.db.seq++, ...fields });
        return { back: true, flash: { success: p ? 'Produk diperbarui. Penawaran yang sudah dibuat tidak ikut berubah.' : 'Produk ditambahkan.' } };
    }

    // ================= Notifikasi =================
    private notifications(r: DemoRequest): Result {
        const u = this.me()!;
        const rows = this.db.notifications
            .filter((n) => n.user_id === u.id)
            .sort((a, b) => b.created_at - a.created_at)
            .map((n) => ({ id: n.id, data: n.data, read: Boolean(n.read_at), created_at: iso(n.created_at) }));
        return { page: 'Notifications/Index', props: { notifications: this.paginate(rows, r, 20, '/notifications') } };
    }
    private readAll(): Result {
        const u = this.me()!;
        this.db.notifications.filter((n) => n.user_id === u.id && !n.read_at).forEach((n) => (n.read_at = Date.now()));
        return { back: true, flash: { success: 'Semua notifikasi ditandai sudah dibaca.' } };
    }
    private openNotification(id: string): Result {
        const n = this.db.notifications.find((x) => x.id === id && x.user_id === this.me()!.id);
        if (!n) throw new NotFound();
        n.read_at = Date.now();
        const p = n.data.params ?? {};
        if (n.data.route === 'deals.show') return { redirect: `/deals/${p.deal}` };
        if (n.data.route === 'quotations.show') return { redirect: `/quotations/${p.quotation}` };
        if (n.data.route === 'activities.index') return { redirect: `/activities?tab=${p.tab ?? 'today'}` };
        return { redirect: '/' };
    }

    // ================= Target & laporan =================
    private targets(r: DemoRequest): Result {
        const raw = str(r.query.get('period'));
        const period = /^\d{4}-(0[1-9]|1[0-2])$/.test(raw) ? raw : todayWib().slice(0, 7);
        const board = new Map(this.crm.leaderboard(`${period}-15`).map((x) => [x.id, x]));
        const prev = shiftMonth(period, -1);
        return {
            page: 'Targets/Index',
            props: {
                period,
                rows: this.db.users
                    .filter((u) => u.role === 'sales' && u.is_active)
                    .sort(byName)
                    .map((u) => ({
                        user_id: u.id,
                        name: u.name,
                        target: board.get(u.id)?.target ?? 0,
                        won: board.get(u.id)?.won ?? 0,
                        previous_target: this.crm.target(prev, [u.id]),
                    })),
            },
        };
    }
    private targetSave(r: DemoRequest): Result {
        const period = str(r.data.period);
        if (!/^\d{4}-(0[1-9]|1[0-2])$/.test(period)) return { errors: { period: 'Periode tidak valid.' } };
        const rows = (Array.isArray(r.data.targets) ? r.data.targets : []) as Record<string, unknown>[];
        const errors: Record<string, string> = {};
        rows.forEach((t, i) => {
            const amount = num(t.amount);
            if (!this.db.users.some((u) => u.id === num(t.user_id) && u.role === 'sales')) errors[`targets.${i}.user_id`] = 'Sales tidak valid.';
            if (amount === null || !Number.isInteger(amount) || amount < 0) errors[`targets.${i}.amount`] = 'Target harus bilangan bulat ≥ 0.';
        });
        if (Object.keys(errors).length) return { errors };
        for (const t of rows) {
            const row = this.db.targets.find((x) => x.user_id === num(t.user_id) && x.period === period);
            if (row) row.amount = Number(t.amount);
            else this.db.targets.push({ id: this.db.seq++, user_id: Number(t.user_id), period, amount: Number(t.amount) });
        }
        return { back: true, flash: { success: `Target ${period} disimpan.` } };
    }
    private range(query: URLSearchParams) {
        const valid = (v: string | null) => (v && isDate(v) ? v : null);
        let to = valid(query.get('to')) ?? todayWib();
        let from = valid(query.get('from')) ?? `${shiftMonth(to.slice(0, 7), -2)}-01`;
        if (from > to) [from, to] = [to, from];
        const yearAgo = `${Number(to.slice(0, 4)) - 1}${to.slice(4)}`;
        if (from < yearAgo) from = yearAgo;
        return { from, to };
    }
    private reports(r: DemoRequest): Result {
        const { from, to } = this.range(r.query);
        const closed = this.db.deals.filter(
            (d) => (d.stage === 'won' || d.stage === 'lost') && d.closed_at && dateWib(d.closed_at) >= from && dateWib(d.closed_at) <= to,
        );
        const reps = this.db.users
            .filter((u) => u.role === 'sales')
            .sort(byName)
            .map((u) => {
                const mine = closed.filter((d) => d.owner_id === u.id);
                const won = mine.filter((d) => d.stage === 'won');
                const lost = mine.length - won.length;
                const wr = this.crm.winRate(from, to, [u.id]);
                return {
                    id: u.id,
                    name: u.name,
                    is_active: u.is_active,
                    won_count: won.length,
                    lost_count: lost,
                    won_amount: won.reduce((s, d) => s + d.amount, 0),
                    win_rate: wr.rate,
                    avg_cycle_days: wr.avg_cycle_days,
                };
            })
            .filter((x) => x.is_active || x.won_count + x.lost_count > 0);
        return {
            page: 'Reports/Index',
            props: {
                filters: { from, to },
                summary: { ...this.crm.winRate(from, to), won_amount: this.crm.wonAmount(from, to) },
                reps,
                lost_reasons: this.crm.lostReasons(from, to),
                monthly: this.crm.monthly(to, 6),
                pipeline: this.crm.pipeline(),
            },
        };
    }

    /** CSV deal (ReportController::exportDeals). */
    exportCsv(query: URLSearchParams): { filename: string; text: string } {
        // Cegah CSV/formula injection seperti ReportController::safeCell
        const safe = (v: unknown) => {
            const s = String(v ?? '');
            const guarded = typeof v === 'string' && Number.isNaN(Number(v)) && /^[=+\-@\t\r]/.test(s) ? `'${s}` : s;
            return /[",\n;]/.test(guarded) ? `"${guarded.replace(/"/g, '""')}"` : guarded;
        };
        const line = (cells: unknown[]) => cells.map(safe).join(',');
        const { from, to } = this.range(query);
        const lines = [line(['No. Deal', 'Judul', 'Pelanggan', 'Sales', 'Tahap', 'Nilai', 'Perkiraan Closing', 'Ditutup', 'Alasan Kalah', 'Sumber', 'Dibuat'])];
        const fmt = (ms: number) => new Intl.DateTimeFormat('sv-SE', { dateStyle: 'short', timeStyle: 'short', timeZone: 'Asia/Jakarta' }).format(new Date(ms));
        for (const d of [...this.db.deals].sort((a, b) => a.id - b.id)) {
            const inRange = d.closed_at && dateWib(d.closed_at) >= from && dateWib(d.closed_at) <= to;
            if (!isOpenStage(d.stage) && !inRange) continue;
            lines.push(
                line([
                    d.number,
                    d.title,
                    this.crm.customer(d.customer_id).name,
                    this.crm.user(d.owner_id).name,
                    STAGE_LABEL[d.stage],
                    d.amount,
                    d.expected_close_date,
                    d.closed_at ? fmt(d.closed_at) : '',
                    d.lost_reason,
                    d.source,
                    dateWib(d.created_at),
                ]),
            );
        }
        return { filename: `deal-${from}-sd-${to}.csv`, text: '\uFEFF' + lines.join('\n') };
    }

    // ================= Pengguna =================
    private users(r: DemoRequest): Result {
        const q = str(r.query.get('q'));
        const role = r.query.get('role') || null;
        const rows = this.db.users
            .filter((u) => (!q || like(u.name, q) || like(u.email, q)) && (!role || u.role === role))
            .sort(byName)
            .map((u) => ({
                id: u.id,
                name: u.name,
                email: u.email,
                department: u.department,
                phone: u.phone,
                is_active: u.is_active,
                role: u.role,
                role_label: ROLE_LABEL[u.role],
            }));
        return {
            page: 'Admin/Users',
            props: {
                users: this.paginate(rows, r, 15, '/admin/users'),
                filters: { q, role },
                roles: (Object.keys(ROLE_LABEL) as Role[]).map((value) => ({ value, label: ROLE_LABEL[value] })),
            },
        };
    }
    private userSave(id: number | null, r: DemoRequest): Result {
        const d = r.data;
        const me = this.me()!;
        const email = str(d.email).toLowerCase();
        const errors: Record<string, string> = {};
        if (str(d.name).length < 2) errors.name = 'Nama minimal 2 karakter.';
        if (!isEmail(email)) errors.email = 'Email harus berupa alamat email yang valid.';
        else if (this.db.users.some((u) => u.email === email && u.id !== id)) errors.email = 'Email sudah digunakan.';
        if (!(str(d.role) in ROLE_LABEL)) errors.role = 'Peran yang dipilih tidak valid.';
        const pw = str(d.password);
        if ((!id || pw) && (pw.length < 8 || !/[A-Za-z]/.test(pw) || !/\d/.test(pw))) errors.password = 'Password minimal 8 karakter, berisi huruf dan angka.';
        if (id === me.id && (str(d.role) !== 'manager' || !bool(d.is_active ?? true)))
            errors.role = 'Tidak bisa menurunkan peran atau menonaktifkan akun sendiri.';
        if (Object.keys(errors).length) return { errors };
        const fields = {
            name: str(d.name),
            email,
            role: str(d.role) as Role,
            department: nullable(d.department),
            phone: nullable(d.phone),
            is_active: d.is_active === undefined ? true : bool(d.is_active),
        };
        if (id) {
            const u = this.find(this.db.users, id);
            Object.assign(u, fields, pw ? { password: pw } : {});
            return { back: true, flash: { success: 'Pengguna diperbarui.' } };
        }
        this.db.users.push({ id: this.db.seq++, ...fields, password: pw });
        return { back: true, flash: { success: 'Pengguna ditambahkan.' } };
    }
}
