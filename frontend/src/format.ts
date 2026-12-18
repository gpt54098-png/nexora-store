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
