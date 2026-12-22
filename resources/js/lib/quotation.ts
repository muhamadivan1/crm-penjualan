/**
 * Salinan 1:1 dari app/Services/QuotationCalculator.php.
 * Dipakai untuk pratinjau total di form penawaran dan di mode demo, sehingga angka
 * yang dilihat pengguna sebelum menyimpan sama persis dengan yang dihitung server.
 */
export interface CalcLine {
    quantity: number;
    unit_price: number;
    discount_percent: number;
}

/** Total satu baris setelah diskon (rupiah utuh, setengah dibulatkan ke atas). */
export const lineTotal = (quantity: number, unitPrice: number, discountPercent: number) => Math.round((quantity * unitPrice * (100 - discountPercent)) / 100);

export function quotationTotals(lines: CalcLine[], taxRate: number) {
    let subtotal = 0;
    let net = 0;
    let max = 0;
    const totals = lines.map((l) => {
        const t = lineTotal(l.quantity, l.unit_price, l.discount_percent);
        subtotal += l.quantity * l.unit_price;
        net += t;
        max = Math.max(max, l.discount_percent);
        return t;
    });
    const tax = Math.round((net * taxRate) / 100);
    return { subtotal, discount_total: subtotal - net, tax_amount: tax, total: net + tax, max_discount_percent: max, lines: totals };
}
