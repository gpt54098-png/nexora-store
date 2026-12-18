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
