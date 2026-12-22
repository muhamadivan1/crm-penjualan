/**
 * "Tabel" in-memory mode demo, mengikuti skema MySQL (lihat migrasi).
 * Waktu disimpan sebagai epoch ms, tanggal tanpa jam sebagai "YYYY-MM-DD", uang sebagai rupiah utuh.
 */
import type { ActivityType, DealStage, QuotationStatus, Role } from '@/types';

export interface UserRow {
    id: number;
    name: string;
    email: string;
    password: string;
    role: Role;
    department: string | null;
    phone: string | null;
    is_active: boolean;
}
export interface CustomerRow {
    id: number;
    code: string;
    name: string;
    industry: string | null;
    city: string | null;
    address: string | null;
    phone: string | null;
    email: string | null;
    website: string | null;
    owner_id: number;
    is_active: boolean;
    created_at: number;
}
export interface ContactRow {
    id: number;
    customer_id: number;
    name: string;
    position: string | null;
    phone: string | null;
    email: string | null;
    is_primary: boolean;
}
export interface ProductRow {
    id: number;
    sku: string;
    name: string;
    unit: string;
    price: number;
    description: string | null;
    is_active: boolean;
}
export interface DealRowDb {
    id: number;
    number: string;
    title: string;
    customer_id: number;
    contact_id: number | null;
    owner_id: number;
    stage: DealStage;
    amount: number;
    expected_close_date: string | null;
    source: string | null;
    lost_reason: string | null;
    lost_note: string | null;
    won_quotation_id: number | null;
    stage_changed_at: number | null;
    closed_at: number | null;
    lock_version: number;
    created_at: number;
    updated_at: number;
}
export interface HistoryRow {
    id: number;
    deal_id: number;
    from_stage: DealStage | null;
    to_stage: DealStage;
    amount: number;
    user_id: number;
    note: string | null;
    created_at: number;
}
export interface ActivityRowDb {
    id: number;
    customer_id: number;
    deal_id: number | null;
    owner_id: number;
    type: ActivityType;
    subject: string;
    notes: string | null;
    due_at: number;
    done_at: number | null;
    outcome: string | null;
    created_at: number;
}
export interface QuotationRowDb {
    id: number;
    number: string;
    deal_id: number;
    created_by: number;
    status: QuotationStatus;
    valid_until: string;
    subtotal: number;
    discount_total: number;
    tax_rate: number;
    tax_amount: number;
    total: number;
    max_discount_percent: number;
    notes: string | null;
    approved_by: number | null;
    submitted_at: number | null;
    approved_at: number | null;
    sent_at: number | null;
    decided_at: number | null;
    review_note: string | null;
    created_at: number;
}
export interface QuotationItemRow {
    id: number;
    quotation_id: number;
    product_id: number;
    description: string | null;
    quantity: number;
    unit_price: number;
    discount_percent: number;
    line_total: number;
}
export interface TargetRow {
    id: number;
    user_id: number;
    period: string;
    amount: number;
}
export interface NotificationRow {
    id: string;
    user_id: number;
    data: { kind: string; title: string; message: string; route: string; params: Record<string, string | number> };
    read_at: number | null;
    created_at: number;
}
/** Konfigurasi dari config/crm.php (ikut diekspor agar demo = aplikasi). */
export interface CrmConfig {
    discount_approval_threshold: number;
    max_discount_percent: number;
    tax_rate: number;
    quotation_valid_days: number;
    max_quotation_lines: number;
    sources: string[];
    industries: string[];
    lost_reasons: string[];
    units: string[];
}

export interface DemoDb {
    config: CrmConfig;
    users: UserRow[];
    customers: CustomerRow[];
    contacts: ContactRow[];
    products: ProductRow[];
    deals: DealRowDb[];
    histories: HistoryRow[];
    activities: ActivityRowDb[];
    quotations: QuotationRowDb[];
    quotation_items: QuotationItemRow[];
    targets: TargetRow[];
    notifications: NotificationRow[];
    /** Penghitung id berikutnya untuk semua tabel. */
    seq: number;
    sessionUserId: number | null;
}
