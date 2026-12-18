import { useEffect, useMemo, useState } from 'react';
import { money, trim } from '../format';

type Category = { id: number; name: string; products_count: number };
type Option = { unit: string; label: string; quantity: number | null; price: number | null };
type Product = {
  id: number;
  name: string;
  sale_mode: 'weight' | 'piece';
  base_unit: 'gram' | 'piece';
  retail_price: number | null;
  available: number;
  is_out: boolean;
  image_path: string | null;
  options?: Option[];
};

type CartLine = { product_id: number; name: string; unit: string; label: string; quantity: number; unitPrice: number };

const CART_KEY = 'nexora_cart';

function readCart(): CartLine[] {
  try {
    return JSON.parse(localStorage.getItem(CART_KEY) ?? '[]');
  } catch {
    return [];
  }
}

function PhotoIcon() {
  return (
    <svg width="40" height="40" viewBox="0 0 24 24" fill="none" aria-hidden="true">
      <rect x="3" y="4" width="18" height="16" rx="3" stroke="#b6c2d1" strokeWidth="1.5" />
      <circle cx="8.5" cy="9.5" r="1.6" fill="#c9d3e0" />
      <path d="M4 17l5-4.5 4 3.5 3-2.5 4 3.5" stroke="#c9d3e0" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
    </svg>
  );
}

export default function Storefront() {
  const [categories, setCategories] = useState<Category[]>([]);
  const [products, setProducts] = useState<Product[]>([]);
  const [categoryId, setCategoryId] = useState<number | null>(null);
  const [query, setQuery] = useState('');
  const [openProduct, setOpenProduct] = useState<Product | null>(null);
  const [chosenUnit, setChosenUnit] = useState('quarter');
  const [chosenQty, setChosenQty] = useState('1');
  const [cart, setCart] = useState<CartLine[]>(readCart);
  const [showCart, setShowCart] = useState(false);
  const [step, setStep] = useState<1 | 2 | 3>(1);
  const [form, setForm] = useState({ customer_name: '', phone: '', address: '' });
  const [placed, setPlaced] = useState<{ number: string; total: number } | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    fetch('/api/store/categories').then((r) => r.json()).then((d) => setCategories(d.categories ?? []));
  }, []);

  useEffect(() => {
    const params = new URLSearchParams();
    if (categoryId) params.set('category_id', String(categoryId));
    if (query.trim()) params.set('q', query.trim());

    // Typing searches as you go, without reloading the page.
    const timer = setTimeout(() => {
      fetch(`/api/store/products?${params}`).then((r) => r.json()).then((d) => setProducts(d.data ?? []));
    }, 250);

    return () => clearTimeout(timer);
  }, [categoryId, query]);

  useEffect(() => {
    localStorage.setItem(CART_KEY, JSON.stringify(cart));
  }, [cart]);

  const total = useMemo(() => cart.reduce((sum, line) => sum + line.unitPrice * line.quantity, 0), [cart]);

  async function open(product: Product) {
    const response = await fetch(`/api/store/products/${product.id}`);
    const detail = (await response.json()).product as Product;
    setOpenProduct(detail);
    setChosenUnit(detail.options?.[0]?.unit ?? 'piece');
    setChosenQty('1');
  }

  function addToCart() {
    if (!openProduct) return;
    const option = openProduct.options?.find((item) => item.unit === chosenUnit);
    if (!option || option.price === null) return;
    const quantity = Number(chosenQty);
    if (!quantity || quantity <= 0) return;

    setCart((current) => {
      const existing = current.findIndex((line) => line.product_id === openProduct.id && line.unit === chosenUnit);
      const line: CartLine = {
        product_id: openProduct.id,
        name: openProduct.name,
        unit: chosenUnit,
        label: option.label,
        quantity,
        unitPrice: option.price ?? 0,
      };
      if (existing >= 0) {
        const copy = [...current];
        copy[existing] = { ...copy[existing], quantity: copy[existing].quantity + quantity };
        return copy;
      }
      return [...current, line];
    });
    setOpenProduct(null);
    setShowCart(true);
  }

  async function placeOrder() {
    setError(null);
    try {
      const response = await fetch('/api/store/orders', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({
          ...form,
          items: cart.map((line) => ({ product_id: line.product_id, unit: line.unit, quantity: line.quantity })),
        }),
      });
      const payload = await response.json();
      if (!response.ok) throw new Error(payload.message ?? 'مش قادر أسجل الأوردر.');
      setPlaced({ number: payload.order.number, total: payload.order.total });
      setCart([]);
      setStep(1);
      setShowCart(false);
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : 'حصل خطأ.');
    }
  }

  return (
    <div className="store">
      <header className="store-head">
        <div className="store-brand">
          <div className="brand-mark">N</div>
          <div>
            <div style={{ fontWeight: 700 }}>NEXORA Store</div>
            <div style={{ fontSize: 12, color: 'var(--muted)' }}>اللي بيظهر موجود</div>
          </div>
        </div>
        <button className="btn btn-primary" onClick={() => setShowCart(true)}>
          السلة ({cart.length})
        </button>
      </header>

      {placed && (
        <div className="alert alert-ok">
          تم تسجيل أوردرك رقم <b>{placed.number}</b> بإجمالي <b>{money(placed.total)}</b>. هنكلمك على {form.phone || 'رقمك'} لتأكيد التوصيل.
        </div>
      )}

      <div className="store-search">
        <input
          type="search"
          placeholder="ابحث باسم الصنف أو الكود…"
          value={query}
          onChange={(event) => setQuery(event.target.value)}
        />
      </div>

      <div className="cat-strip">
        <button className={`cat-chip ${categoryId === null ? 'active' : ''}`} onClick={() => setCategoryId(null)}>
          كل الأقسام
        </button>
        {categories.map((category) => (
          <button
            key={category.id}
            className={`cat-chip ${categoryId === category.id ? 'active' : ''}`}
            onClick={() => setCategoryId(category.id)}
          >
            {category.name} <span className="cat-count">{category.products_count}</span>
          </button>
        ))}
      </div>

      <div className="product-grid">
        {products.map((product) => (
          <button key={product.id} className="product-card" onClick={() => void open(product)}>
            <div className="product-photo">
              {product.image_path ? <img src={product.image_path} alt={product.name} /> : <PhotoIcon />}
            </div>
            <div className="product-name">{product.name}</div>
            <div className="product-price">
              {product.sale_mode === 'weight'
                ? `الكيلو ${money(product.retail_price)}`
                : money(product.retail_price)}
            </div>
            <div className="product-foot">
              {product.is_out ? <span className="chip chip-out">خلص</span> : <span className="chip chip-ok">متاح</span>}
            </div>
          </button>
        ))}
        {products.length === 0 && <div className="spinner">مفيش أصناف في القسم ده.</div>}
      </div>

      {openProduct && (
        <div className="sheet-backdrop" onClick={() => setOpenProduct(null)}>
          <div className="sheet" onClick={(event) => event.stopPropagation()}>
            <div className="product-photo big">
              {openProduct.image_path ? <img src={openProduct.image_path} alt={openProduct.name} /> : <PhotoIcon />}
            </div>
            <h3 style={{ margin: '12px 0 4px' }}>{openProduct.name}</h3>
            <p className="muted" style={{ marginTop: 0, fontSize: 13 }}>
              {openProduct.is_out ? 'خلص حاليًا' : `المتاح: ${trim(openProduct.available)} ${openProduct.base_unit === 'gram' ? 'جرام' : 'قطعة'}`}
            </p>

            <div className="option-list">
              {openProduct.options?.map((option) => (
                <button
                  key={option.unit}
                  className={`option ${chosenUnit === option.unit ? 'active' : ''}`}
                  onClick={() => setChosenUnit(option.unit)}
                  disabled={option.price === null}
                >
                  <span>{option.label}</span>
                  <b>{option.price === null ? '—' : money(option.price)}</b>
                </button>
              ))}
            </div>

            <div className="field" style={{ marginTop: 12 }}>
              <label>{chosenUnit === 'gram' ? 'الوزن بالجرام' : 'الكمية'}</label>
              <input type="number" min="0.25" step="0.25" value={chosenQty} onChange={(event) => setChosenQty(event.target.value)} />
            </div>

            <button className="btn btn-primary" style={{ width: '100%', marginTop: 14 }} onClick={addToCart} disabled={openProduct.is_out}>
              {openProduct.is_out ? 'خلص' : 'أضف للسلة'}
            </button>
          </div>
        </div>
      )}

      {showCart && (
        <div className="sheet-backdrop" onClick={() => setShowCart(false)}>
          <div className="sheet" onClick={(event) => event.stopPropagation()}>
            <h3 style={{ marginTop: 0 }}>السلة</h3>

            {cart.length === 0 && <p className="muted">السلة فاضية.</p>}

            {cart.map((line, index) => (
              <div key={`${line.product_id}-${line.unit}`} className="cart-line">
                <div>
                  <div style={{ fontWeight: 600 }}>{line.name}</div>
                  <div className="muted" style={{ fontSize: 12 }}>{line.label} × {trim(line.quantity)}</div>
                </div>
                <div style={{ display: 'flex', alignItems: 'center', gap: 8 }}>
                  <b>{money(line.unitPrice * line.quantity)}</b>
                  <button
                    className="btn btn-sm btn-ghost"
                    onClick={() => setCart((current) => current.filter((_, position) => position !== index))}
                  >
                    ✕
                  </button>
                </div>
              </div>
            ))}

            {cart.length > 0 && (
              <>
                <div className="cart-total">
                  <span>الإجمالي</span>
                  <b>{money(total)}</b>
                </div>

                {step === 1 && (
                  <>
                    <div className="field"><label>اسمك *</label><input value={form.customer_name} onChange={(e) => setForm({ ...form, customer_name: e.target.value })} /></div>
                    <div className="field" style={{ marginTop: 10 }}><label>الموبايل *</label><input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} /></div>
                    <div className="field" style={{ marginTop: 10 }}><label>العنوان</label><input value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} /></div>
                    <button className="btn btn-primary" style={{ width: '100%', marginTop: 14 }} onClick={() => setStep(2)} disabled={!form.customer_name || !form.phone}>
                      التالي
                    </button>
                  </>
                )}

                {step === 2 && (
                  <>
                    <div className="alert alert-info">الدفع عند الاستلام. هنكلمك لتأكيد الميعاد.</div>
                    <button className="btn btn-primary" style={{ width: '100%' }} onClick={() => setStep(3)}>التالي</button>
                    <button className="btn btn-ghost" style={{ width: '100%', marginTop: 8 }} onClick={() => setStep(1)}>رجوع</button>
                  </>
                )}

                {step === 3 && (
                  <>
                    <div className="alert alert-info">راجع طلبك: {cart.length} صنف — الإجمالي {money(total)}.</div>
                    {error && <div className="alert alert-error">{error}</div>}
                    <button className="btn btn-primary" style={{ width: '100%' }} onClick={() => void placeOrder()}>تأكيد الأوردر</button>
                    <button className="btn btn-ghost" style={{ width: '100%', marginTop: 8 }} onClick={() => setStep(2)}>رجوع</button>
                  </>
                )}
              </>
            )}
          </div>
        </div>
      )}
    </div>
  );
}
