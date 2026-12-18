import type { Category, DeliveryZone, PaymentMethod, Product, TrackedOrder } from './types';
import { DEMO_CATEGORIES, DEMO_PAYMENT_METHODS, DEMO_PRODUCTS, DEMO_SETTINGS, DEMO_ZONES } from './demo-data';

/**
 * The storefront API, answered in the browser.
 *
 * The static demo on Cloudflare Pages has no server: the catalogue is baked in
 * from the app's own demo seeder, the cart lives in localStorage, and an order
 * is written to localStorage instead of to the ERP. Nothing here is a real
 * order, a real price or real stock, and the page says so.
 */

const ORDERS_KEY = 'nexora.demo.orders.v1';

type DemoOrder = {
  number: string;
  phone: string;
  customer_name: string;
  address?: string;
  zone_name: string | null;
  items_total: number;
  shipping: number;
  total: number;
  status: string;
  placed_at: string;
  lines: { name: string; quantity: number; unit: string; line_total: number }[];
};

function readOrders(): DemoOrder[] {
  try {
    const raw = localStorage.getItem(ORDERS_KEY);
    return raw ? (JSON.parse(raw) as DemoOrder[]) : [];
  } catch {
    return [];
  }
}

function writeOrders(orders: DemoOrder[]) {
  try {
    localStorage.setItem(ORDERS_KEY, JSON.stringify(orders.slice(0, 30)));
  } catch {
    // A full or blocked storage must not break the demo flow.
  }
}

const products = DEMO_PRODUCTS.data as unknown as Product[];

function delay<T>(value: T, ms = 220): Promise<T> {
  return new Promise((resolve) => setTimeout(() => resolve(value), ms));
}

function nextNumber(): string {
  const orders = readOrders();
  const stamp = new Date();
  const day = `${stamp.getFullYear()}`.slice(2) + String(stamp.getMonth() + 1).padStart(2, '0') + String(stamp.getDate()).padStart(2, '0');
  return `NX-${day}-${String(orders.length + 1).padStart(3, '0')}`;
}

export const demoStoreApi = {
  categories: () => delay({ categories: DEMO_CATEGORIES.categories as unknown as Category[] }),

  products: (params: { q?: string; category_id?: number; per_page?: number } = {}) => {
    const q = (params.q ?? '').trim();
    const filtered = products.filter((product) => {
      if (params.category_id && product.category_id !== params.category_id) return false;
      if (!q) return true;
      return `${product.name} ${product.brand ?? ''}`.includes(q);
    });
    return delay({ data: filtered.slice(0, params.per_page ?? 60), total: filtered.length });
  },

  product: (id: number) => {
    const found = products.find((product) => product.id === id);
    if (!found) return Promise.reject(new Error('الصنف ده مش موجود في نسخة العرض.'));
    return delay({ product: found });
  },

  track: async (number: string, phone: string) => {
    const order = readOrders().find((row) => row.number === number && row.phone === phone);
    if (!order) throw new Error('مفيش أوردر بالرقم ده على الموبايل ده.');
    return { order: order as unknown as TrackedOrder };
  },

  deliveryZones: async (): Promise<{ zones: DeliveryZone[] }> => delay({ zones: DEMO_ZONES.zones as unknown as DeliveryZone[] }),

  paymentMethods: async (): Promise<{ methods: PaymentMethod[] }> =>
    delay({ methods: DEMO_PAYMENT_METHODS.methods as unknown as PaymentMethod[] }),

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
    const zone = (DEMO_ZONES.zones as unknown as DeliveryZone[]).find((row) => row.id === payload.shipping_zone_id) ?? null;
    const lines = payload.items.map((item) => {
      const product = products.find((row) => row.id === item.product_id);
      const unitPrice = Number(product?.retail_price ?? 0);
      const lineTotal = unitPrice * item.quantity;
      return {
        name: product?.name ?? 'صنف',
        quantity: item.quantity,
        unit: item.unit,
        line_total: lineTotal,
      };
    });
    const itemsTotal = lines.reduce((sum, line) => sum + line.line_total, 0);
    const shipping = zone ? (zone.free_over && itemsTotal >= zone.free_over ? 0 : zone.fee) : 0;
    const order: DemoOrder = {
      number: nextNumber(),
      phone: payload.phone,
      customer_name: payload.customer_name,
      address: payload.address,
      zone_name: zone?.name ?? null,
      items_total: itemsTotal,
      shipping,
      total: itemsTotal + shipping,
      status: 'new',
      placed_at: new Date().toISOString(),
      lines,
    };
    writeOrders([order, ...readOrders()]);
    return delay(
      {
        order: {
          number: order.number,
          total: order.total,
          confirmation: { required: true, channel: 'whatsapp', status: 'demo' },
          deposit: null,
        },
        message: 'تم تسجيل الأوردر في نسخة العرض على المتصفح ده — مش أوردر حقيقي ومش بيوصل للمخزن.',
      },
      400,
    );
  },

  /** Not part of the real API: the demo banner reads the same settings shape. */
  settings: async () => delay(DEMO_SETTINGS),
};
