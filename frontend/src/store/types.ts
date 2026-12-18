export type UnitOption = {
  unit: string;
  label: string;
  quantity: number | null;
  price: number | null;
};

export type Product = {
  id: number;
  name: string;
  brand: string | null;
  category_id: number | null;
  image_path: string | null;
  images?: string[];
  package_label: string;
  weight_grams: number | null;
  sale_mode: 'weight' | 'piece';
  base_unit: 'gram' | 'piece';
  retail_price: number | null;
  available: number;
  is_out: boolean;
  description: string | null;
  box: { quantity: number; price: number | null } | null;
  carton: { quantity: number; price: number | null } | null;
  options?: UnitOption[];
};

export type Category = {
  id: number;
  name: string;
  slug: string;
  image_path: string | null;
  images?: string[];
  products_count: number;
};

export type CartLine = {
  key: string;
  product_id: number;
  name: string;
  image: string | null;
  unit: string;
  unit_label: string;
  quantity: number;
  price: number;
};

export type TrackedOrder = {
  number: string;
  status: string;
  sync_state: string;
  total: number;
  placed_at: string | null;
  items: { name: string; quantity_base: number; line_total: number }[];
  invoice: { number: string; status: string; url: string | null } | null;
  confirmation?: { required: boolean; channel: string | null; status: string };
  deposit?: { percent: number; status: string; arrangement: string } | null;
};

export type DeliveryZone = {
  id: number;
  name: string;
  fee: number;
  free_over: number | null;
  min_order: number;
  delivery_time: string | null;
};

export type PaymentMethod = {
  key: string;
  label: string;
  number: string | null;
  available: boolean;
};
