export type Profile = { name: string; phone: string; address: string };
export type SavedOrder = { number: string; total: number; at: string };

const PROFILE_KEY = 'nexora_profile_v1';
const ORDERS_KEY = 'nexora_orders_v1';

export function readProfile(): Profile {
  try {
    const raw = localStorage.getItem(PROFILE_KEY);
    const parsed = raw ? JSON.parse(raw) : null;
    return { name: parsed?.name ?? '', phone: parsed?.phone ?? '', address: parsed?.address ?? '' };
  } catch {
    return { name: '', phone: '', address: '' };
  }
}

export function saveProfile(profile: Profile): void {
  localStorage.setItem(PROFILE_KEY, JSON.stringify(profile));
}

export function readOrders(): SavedOrder[] {
  try {
    const raw = localStorage.getItem(ORDERS_KEY);
    const parsed = raw ? JSON.parse(raw) : [];
    return Array.isArray(parsed) ? parsed : [];
  } catch {
    return [];
  }
}

export function saveOrder(order: SavedOrder): void {
  const orders = readOrders().filter((item) => item.number !== order.number);
  localStorage.setItem(ORDERS_KEY, JSON.stringify([order, ...orders].slice(0, 20)));
}
