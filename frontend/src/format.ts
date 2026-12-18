export function quantity(value: number, baseUnit: string): string {
  const rounded = Math.round(value * 1000) / 1000;
  if (baseUnit === 'gram') {
    return rounded >= 1000 ? `${toArabicDigits(trim(rounded / 1000))} كجم` : `${toArabicDigits(trim(rounded))} جرام`;
  }
  return `${toArabicDigits(trim(rounded))} قطعة`;
}

export function trim(value: number): string {
  return (Math.round(value * 1000) / 1000).toString();
}

export function money(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—';
  return `${toArabicDigits(value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })).replace(/\./g, '٫')} ج.م`;
}

/** Dashboard counters and table cells use the same digits as the store. */
export function num(value: number | null | undefined, maxFractionDigits = 0): string {
  if (value === null || value === undefined) return '—';
  return toArabicDigits(value.toLocaleString('en-US', { maximumFractionDigits: maxFractionDigits })).replace(/\./g, '٫');
}

export const STATUS_LABELS: Record<string, string> = {
  new: 'جديد',
  accepted: 'مقبول',
  preparing: 'قيد التجهيز',
  out_for_delivery: 'خرج للتوصيل',
  delivered: 'تم التسليم',
  cancelled: 'ملغي',
};

export const REASON_LABELS: Record<string, string> = {
  opening: 'رصيد افتتاحي',
  purchase: 'مشتريات',
  sale: 'بيع',
  cancel_return: 'إرجاع إلغاء',
  adjustment: 'تسوية',
  import: 'استيراد',
  damaged: 'تالف',
};

/** Egyptian local number → international for wa.me (01012345678 → 201012345678). */
export function waPhone(phone: string): string {
  const digits = (phone || '').replace(/\D/g, '');
  if (digits.startsWith('20')) return digits;
  if (digits.startsWith('0')) return `20${digits.slice(1)}`;
  return digits;
}

/** The ready-to-send WhatsApp message for an order: what the customer ordered, and the final total. */
export function orderWhatsappText(order: any, companyName = 'NEXORA Store'): string {
  const lines: string[] = [];
  lines.push(`${companyName} — أوردر رقم ${order.number}`);
  lines.push(`أهلاً ${order.customer_name}،`);
  lines.push('');
  lines.push('الأصناف:');
  for (const item of order.items ?? []) {
    lines.push(`• ${item.name_snapshot} — ${trim(item.quantity_base)} × ${money(item.line_total)}`);
  }
  lines.push('');
  lines.push(`الإجمالي: ${money(order.total)}`);
  if (order.shipping_fee) lines.push(`(منها شحن ${money(order.shipping_fee)})`);
  lines.push('');
  lines.push(`الحالة: ${STATUS_LABELS[order.status] ?? order.status}`);
  return lines.join('\n');
}

export function whatsappLink(phone: string, text: string): string {
  return `https://wa.me/${waPhone(phone)}?text=${encodeURIComponent(text)}`;
}

/** Quantities with thousands separators: 1,500 جرام not 1500. */
export function qty(value: number): string {
  return num(value, 3);
}

const ARABIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

/**
 * The whole storefront shows Arabic-Indic digits (٠١٢٣٤٥٦٧٨٩). Every number a
 * customer sees goes through here — prices, weights, quantities, counts — so the
 * page never mixes ١٢ with 12.
 */
export function toArabicDigits(input: string | number): string {
  return String(input).replace(/[0-9]/g, (digit) => ARABIC_DIGITS[Number(digit)]);
}

/** 1234.5 → ١,٢٣٤٫٥ (Arabic decimal mark, Latin thousands separator). */
export function arNum(value: number, maxFractionDigits = 2): string {
  return toArabicDigits(value.toLocaleString('en-US', { maximumFractionDigits: maxFractionDigits }))
    .replace(/\./g, '٫');
}

/** 480 → ٤٨٠ ج.م */
export function arMoney(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—';
  return `${arNum(value)} ج.م`;
}
