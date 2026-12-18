const BASE = '/api';

export type User = { id: number; name: string; email: string; role: string };

export type StockRow = {
  id: number;
  name: string;
  sku: string | null;
  category: string | null;
  sale_mode: 'weight' | 'piece';
  base_unit: 'gram' | 'piece';
  quantity: number;
  low_stock_threshold: number;
  retail_price: number | null;
  wholesale_price: number | null;
  is_low: boolean;
};

export type Order = {
  id: number;
  number: string;
  status: string;
  channel: string;
  customer_name: string;
  phone: string;
  total: number;
  created_at: string;
  items?: OrderItem[];
};

export type OrderItem = {
  id: number;
  name_snapshot: string;
  unit_code: string;
  quantity_base: number;
  line_total: number;
};

export type Move = {
  id: number;
  delta: number;
  quantity_after: number;
  reason: string;
  order_number: string | null;
  note: string | null;
  created_at: string;
  product?: { id: number; name: string; base_unit: string };
};

let token: string | null = localStorage.getItem('nexora_token');

export function setToken(value: string | null) {
  token = value;
  if (value) localStorage.setItem('nexora_token', value);
  else localStorage.removeItem('nexora_token');
}

export function hasToken() {
  return Boolean(token);
}

export class ApiError extends Error {
  status: number;
  /** Laravel validation errors: field => first message. */
  errors?: Record<string, string>;

  constructor(message: string, status: number, errors?: Record<string, string>) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

async function request<T>(path: string, init: RequestInit = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: 'application/json' };
  if (!(init.body instanceof FormData)) headers['Content-Type'] = 'application/json';
  if (token) headers.Authorization = `Bearer ${token}`;

  const response = await fetch(BASE + path, { ...init, headers: { ...headers, ...(init.headers as any) } });
  const payload = response.status === 204 ? null : await response.json().catch(() => null);

  if (!response.ok) {
    const message = payload?.message ?? 'حصل خطأ غير متوقع.';
    const errors = payload?.errors
      ? Object.fromEntries(Object.entries(payload.errors).map(([key, value]) => [key, (value as string[])[0]]))
      : undefined;
    throw new ApiError(message, response.status, errors as Record<string, string> | undefined);
  }

  return payload as T;
}

export const api = {
  login: (email: string, password: string) =>
    request<{ token: string; user: User }>('/auth/login', {
      method: 'POST',
      body: JSON.stringify({ email, password }),
    }),

  me: () => request<{ user: User }>('/me'),

  storeSettings: () =>
    request<{
      settings: { phone: string | null; whatsapp: string | null; vodafone_cash: string | null; instapay: string | null };
      wallets_enabled: boolean;
      confirmation_channel: string | null;
      zones: { id: number; name: string; fee: number; free_over: number | null; min_order: number; delivery_time: string | null }[];
    }>('/store-settings'),

  saveStoreSettings: (payload: {
    phone?: string | null;
    whatsapp?: string | null;
    vodafone_cash?: string | null;
    instapay?: string | null;
    delivery_times?: Record<number, string | null>;
  }) =>
    request<{ message: string; wallets_enabled: boolean; confirmation_channel: string | null }>('/store-settings', {
      method: 'PUT',
      body: JSON.stringify(payload),
    }),

  dashboard: () =>
    request<{
      stock: { products: number; out_of_stock: number; low: number };
      orders: { today: number; new: number; revenue_today: number };
      recent_orders: {
        id: number;
        number: string;
        customer_name: string;
        status: string;
        channel: string;
        total: number;
        created_at: string | null;
      }[];
      low_stock: {
        id: number;
        name: string;
        sku: string | null;
        base_unit: 'gram' | 'piece';
        quantity: number;
        threshold: number;
        out: boolean;
      }[];
      products: number;
    }>('/dashboard'),

  stock: (query = '') => request<{ items: StockRow[]; summary: { products: number; out: number; low: number } }>(`/stock${query}`),

  setStock: (productId: number, quantity: number, reason: string, note?: string) =>
    request<{ product_id: number; quantity: number }>(`/stock/${productId}`, {
      method: 'PUT',
      body: JSON.stringify({ quantity, reason, note }),
    }),

  moves: (productId?: number) => request<{ data: Move[] }>(`/stock/moves${productId ? `?product_id=${productId}` : ''}`),

  products: (query = '') => request<{ data: any[] }>(`/products${query}`),

  categories: () => request<{ categories: { id: number; name: string }[] }>('/categories'),

  uploadImage: (productId: number, file: File) => {
    const body = new FormData();
    body.append('image', file);
    return request<{ product: any }>(`/products/${productId}/image`, { method: 'POST', body });
  },

  uploadImages: (productId: number, files: File[]) => {
    const body = new FormData();
    files.forEach((file) => body.append('images[]', file));
    return request<{ product: any }>(`/products/${productId}/images`, { method: 'POST', body });
  },

  deleteImage: (productId: number, path: string) =>
    request<{ product: any }>(`/products/${productId}/images`, {
      method: 'DELETE',
      body: JSON.stringify({ path }),
    }),

  createProduct: (payload: Record<string, unknown>) =>
    request<{ product: any }>('/products', { method: 'POST', body: JSON.stringify(payload) }),

  orders: () => request<{ data: Order[] }>('/orders'),

  createOrder: (payload: Record<string, unknown>) =>
    request<{ order: Order }>('/orders', { method: 'POST', body: JSON.stringify(payload) }),

  setOrderStatus: (id: number, status: string) =>
    request<{ order: Order }>(`/orders/${id}/status`, { method: 'PATCH', body: JSON.stringify({ status }) }),

  cancelOrder: (id: number, reason?: string) =>
    request<{ order: Order }>(`/orders/${id}/cancel`, { method: 'POST', body: JSON.stringify({ reason }) }),

  trader: {
    me: () => request<{ trader: any }>('/trader/me'),
    products: (q = '') => request<{ data: any[] }>(`/trader/products${q}`),
    orders: () => request<{ data: any[] }>('/trader/orders'),
    statement: () => request<{ opening_balance: number; balance: number; available_credit: number; lines: any[] }>('/trader/statement'),
    order: (payload: Record<string, unknown>) =>
      request<{ order: any }>('/trader/orders', { method: 'POST', body: JSON.stringify(payload) }),
  },

  previewImport: (file: File) => {
    const body = new FormData();
    body.append('file', file);
    return request<{ rows: any[]; summary: { total: number; create: number; update: number; error: number } }>(
      '/imports/preview',
      { method: 'POST', body },
    );
  },

  commitImport: (file: File) => {
    const body = new FormData();
    body.append('file', file);
    return request<{ import: any }>('/imports/commit', { method: 'POST', body });
  },
};
