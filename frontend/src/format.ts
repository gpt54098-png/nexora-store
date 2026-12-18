export function quantity(value: number, baseUnit: string): string {
  const rounded = Math.round(value * 1000) / 1000;
  if (baseUnit === 'gram') {
    return rounded >= 1000 ? `${trim(rounded / 1000)} كجم` : `${trim(rounded)} جرام`;
  }
  return `${trim(rounded)} قطعة`;
}

export function trim(value: number): string {
  return (Math.round(value * 1000) / 1000).toString();
}

export function money(value: number | null | undefined): string {
  if (value === null || value === undefined) return '—';
  return `${value.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ج.م`;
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
  return value.toLocaleString('en-US', { maximumFractionDigits: 3 });
}
