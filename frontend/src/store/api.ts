import type { Category, DeliveryZone, PaymentMethod, Product, TrackedOrder } from './types';
import { demoStoreApi } from './demoApi';

const BASE = '/api/store';

async function get<T>(path: string): Promise<T> {
  const response = await fetch(BASE + path, { headers: { Accept: 'application/json' } });
  if (!response.ok) throw new Error('مش قادر أجيب البيانات دلوقتي.');
  return (await response.json()) as T;
}

const realStoreApi = {
  categories: () => get<{ categories: Category[] }>('/categories'),

  products: (params: { q?: string; category_id?: number; per_page?: number } = {}) => {
    const search = new URLSearchParams();
    if (params.q) search.set('q', params.q);
    if (params.category_id) search.set('category_id', String(params.category_id));
    search.set('per_page', String(params.per_page ?? 60));
    return get<{ data: Product[]; total: number }>(`/products?${search.toString()}`);
  },

  product: (id: number) => get<{ product: Product }>(`/products/${id}`),

  track: async (number: string, phone: string) => {
    const response = await fetch(`${BASE}/orders/${encodeURIComponent(number)}?phone=${encodeURIComponent(phone)}`, {
      headers: { Accept: 'application/json' },
    });
    const body = await response.json().catch(() => null);
    if (!response.ok) throw new Error(body?.message ?? 'مفيش أوردر بالرقم ده على الموبايل ده.');
    return body as { order: TrackedOrder };
  },

  deliveryZones: async (): Promise<{ zones: DeliveryZone[] }> => get('/delivery-zones'),
  paymentMethods: async (): Promise<{ methods: PaymentMethod[] }> => get('/payment-methods'),
  placeOrder: async (payload: {
    customer_name: string;
    phone: string;
    address?: string;
    notes?: string;
    shipping_zone_id?: number | null;
    payment_method?: string;
    is_occasion?: boolean;
    items: { product_id: number; unit: string; quantity: number }[];
  }) => {
    const response = await fetch(`${BASE}/orders`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    });
    const body = await response.json().catch(() => null);
    if (!response.ok) {
      throw new Error(body?.message ?? 'مش قادر أسجّل الأوردر دلوقتي.');
    }
    return body as {
      order: {
        number: string;
        total: number;
        confirmation?: { required: boolean; channel: string | null; status: string };
        deposit?: { percent: number; status: string; arrangement: string } | null;
      };
      message: string;
    };
  },
};

/**
 * The static browser demo (VITE_DEMO=1) has no server: the same calls are
 * answered from the baked demo catalogue and localStorage. Everywhere else this
 * is the real API.
 */
export const storeApi = (import.meta.env.VITE_DEMO === '1' ? demoStoreApi : realStoreApi) as typeof realStoreApi;

/** Product images live under Laravel's public/ for demo assets and uploads alike. */
export function imageUrl(path: string | null | undefined): string | null {
  if (!path) return null;
  return path;
}
