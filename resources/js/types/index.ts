/** Tipe data yang dikirim controller Laravel ke halaman Vue (lihat app/Support/Present.php). */
export type Role = 'manager' | 'sales';
export type DealStage = 'prospecting' | 'qualification' | 'proposal' | 'negotiation' | 'won' | 'lost';
export type QuotationStatus = 'draft' | 'pending_approval' | 'approved' | 'sent' | 'accepted' | 'rejected' | 'expired' | 'cancelled';
export type ActivityType = 'call' | 'meeting' | 'email' | 'task';

export interface Option<T = string> {
    value: T;
    label: string;
}

export interface StageOption extends Option<DealStage> {
    probability: number;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: Role;
    role_label: string;
    department: string | null;
}

export interface SharedProps {
    app: { name: string };
    auth: { user: AuthUser | null };
    unreadNotifications: number;
    flash: { success: string | null; error: string | null };
    [key: string]: unknown;
}

/** Hasil ->paginate() Laravel (tanpa API Resource). */
export interface Paginated<T> {
    data: T[];
    links: PageLink[];
    current_page: number;
    last_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface PageLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Ref {
    id: number;
    name: string;
}

export interface OwnerOption extends Ref {
    role: Role;
}

/** Satu baris deal (Present::deal). */
export interface DealRow {
    id: number;
    number: string;
    title: string;
    stage: DealStage;
    stage_label: string;
    amount: number;
    weighted: number;
    expected_close_date: string | null;
    is_stale: boolean;
    customer: Ref;
    owner: Ref;
    lock_version: number;
    closed_at: string | null;
    updated_at: string;
}

/** Satu aktivitas follow-up (Present::activity). */
export interface ActivityRow {
    id: number;
    type: ActivityType;
    type_label: string;
    subject: string;
    notes: string | null;
    due_at: string;
    done_at: string | null;
    outcome: string | null;
    is_overdue: boolean;
    customer: Ref;
    deal: { id: number; number: string; title: string } | null;
    owner: Ref;
    can_update: boolean;
}

/** Satu baris penawaran di daftar (Present::quotation). */
export interface QuotationRow {
    id: number;
    number: string;
    status: QuotationStatus;
    status_label: string;
    total: number;
    max_discount_percent: number;
    valid_until: string;
    created_at: string;
    deal: { id: number; number: string; title: string };
    customer: Ref;
    creator: string;
    can_approve?: boolean;
}

export interface ProductOption {
    id: number;
    sku: string;
    name: string;
    unit: string;
    price: number;
}

export interface CustomerOption {
    id: number;
    code: string;
    name: string;
    owner_id: number;
    contacts: { id: number; name: string; position: string | null }[];
}

/** Satu baris produk di form penawaran. */
export interface QuotationLine {
    product_id: number | null;
    description: string | null;
    quantity: number | null;
    unit_price: number | null;
    discount_percent: number | null;
}

export interface QuotationRules {
    tax_rate: number;
    approval_threshold: number;
    max_discount: number;
    max_lines: number;
}

export interface PipelineStage {
    stage: DealStage;
    label: string;
    probability: number;
    count: number;
    amount: number;
    weighted: number;
}

export interface MonthlyPoint {
    period: string;
    won: number;
    target: number;
}
