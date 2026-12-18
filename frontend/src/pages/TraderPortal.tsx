import { useEffect, useState } from 'react';
import { api } from '../api';
import { money, qty, trim } from '../format';

export default function TraderPortal() {
  const [me, setMe] = useState<any>(null);
  const [products, setProducts] = useState<any[]>([]);
  const [orders, setOrders] = useState<any[]>([]);
  const [statement, setStatement] = useState<any>(null);
  const [tab, setTab] = useState<'catalogue' | 'orders' | 'statement'>('catalogue');
  const [query, setQuery] = useState('');
  const [cart, setCart] = useState<Record<number, number>>({});
  const [message, setMessage] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function load() {
    const [profile, list, myOrders, account] = await Promise.all([
      api.trader.me(),
      api.trader.products(query ? `?q=${encodeURIComponent(query)}` : ''),
      api.trader.orders(),
      api.trader.statement(),
    ]);
    setMe(profile.trader);
    setProducts(list.data);
    setOrders(myOrders.data);
    setStatement(account);
  }

  useEffect(() => {
    void load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => {
      api.trader.products(query ? `?q=${encodeURIComponent(query)}` : '').then((list) => setProducts(list.data));
    }, 250);
    return () => clearTimeout(timer);
  }, [query]);

  async function submitOrder() {
    setError(null);
    setMessage(null);
    const items = Object.entries(cart)
      .filter(([, quantity]) => quantity > 0)
      .map(([productId, quantity]) => {
        const product = products.find((item) => item.id === Number(productId));
        return { product_id: Number(productId), unit: product?.unit ?? 'piece', quantity };
      });

    if (items.length === 0) {
      setError('السلة فاضية.');
      return;
    }

    try {
      const result = await api.trader.order({ items });
      setMessage(`اتسجل أوردر ${result.order.number} على حسابك بإجمالي ${money(result.order.total)}.`);
      setCart({});
      await load();
      setTab('orders');
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : 'مش قادر أسجل الأوردر.');
    }
  }

  /** How much this trader can actually order: stock, expressed in the unit they type in. */
  function maxFor(product: any): number {
    const available = Number(product.available ?? 0);
    const inKilos = product.unit === 'kilo' ? available / 1000 : available;
    return Math.max(0, Math.floor(inKilos * 1000) / 1000);
  }

  if (!me) return <div className="spinner">جارٍ التحميل…</div>;

  const cartCount = Object.values(cart).reduce((sum, quantity) => sum + (quantity || 0), 0);
  const cartTotal = Object.entries(cart).reduce((sum, [productId, quantity]) => {
    const product = products.find((item) => item.id === Number(productId));
    return sum + (product?.my_price ?? 0) * (quantity || 0);
  }, 0);

  return (
    <div className="store">
      <header className="store-head">
        <div className="store-brand">
          <div className="brand-mark">N</div>
          <div>
            <div style={{ fontWeight: 700 }}>{me.company_name || me.name}</div>
            <div className="brand-tagline" style={{ fontSize: 12, color: 'var(--muted)' }}>حساب تاجر — أسعارك أنت</div>
          </div>
        </div>
        <div className="trader-bar">
          <div style={{ textAlign: 'left', lineHeight: 1.25 }}>
            <div style={{ fontSize: 11.5, color: 'var(--muted)' }}>إجمالي السلة</div>
            <div style={{ fontWeight: 700, fontSize: 16 }}>{money(cartTotal)}</div>
          </div>
          <button className="btn btn-primary" onClick={() => void submitOrder()} disabled={cartCount === 0}>
            تأكيد الأوردر
          </button>
        </div>
      </header>

      <div className="stats" style={{ marginBottom: 16 }}>
        <div className="stat">
          <div className="stat-label">المستحق عليك</div>
          <div className="stat-value" style={{ fontSize: 22 }}>{money(me.balance)}</div>
        </div>
        <div className="stat">
          <div className="stat-label">حد الائتمان</div>
          <div className="stat-value" style={{ fontSize: 22 }}>{money(me.credit_limit)}</div>
        </div>
        <div className="stat">
          <div className="stat-label">المتاح لك</div>
          <div className="stat-value" style={{ fontSize: 22, color: 'var(--ok)' }}>{money(me.available_credit)}</div>
        </div>
        <div className="stat">
          <div className="stat-label">أوردراتك</div>
          <div className="stat-value" style={{ fontSize: 22 }}>{orders.length}</div>
        </div>
      </div>

      {message && <div className="alert alert-ok">{message}</div>}
      {error && <div className="alert alert-error">{error}</div>}

      <div className="cat-strip">
        <button className={`cat-chip ${tab === 'catalogue' ? 'active' : ''}`} onClick={() => setTab('catalogue')}>الكتالوج وأسعاري</button>
        <button className={`cat-chip ${tab === 'orders' ? 'active' : ''}`} onClick={() => setTab('orders')}>أوردراتي</button>
        <button className={`cat-chip ${tab === 'statement' ? 'active' : ''}`} onClick={() => setTab('statement')}>كشف الحساب</button>
      </div>

      {tab === 'catalogue' && (
        <>
          <div className="store-search">
            <input type="search" placeholder="ابحث باسم الصنف أو الكود…" value={query} onChange={(event) => setQuery(event.target.value)} />
          </div>

          <div className="card">
            <div className="table-wrap">
              <table className="cards">
                <thead>
                  <tr>
                    <th>الصنف</th>
                    <th>سعرك</th>
                    <th>سعر الكرتونة</th>
                    <th>المتاح</th>
                    <th>الكمية</th>
                  </tr>
                </thead>
                <tbody>
                  {products.map((product) => (
                    <tr key={product.id}>
                      <td data-label="الصنف" style={{ fontWeight: 600 }}>{product.name}</td>
                      <td data-label="سعرك" className="num">
                        {product.my_price === null ? (
                          '—'
                        ) : (
                          <div>
                            <div>{product.unit === 'kilo' ? `الكيلو ${money(product.my_price)}` : money(product.my_price)}</div>
                            <div className={`price-tag ${product.price_source === 'trader' ? 'own' : ''}`}>
                              {product.price_source === 'trader' ? 'سعرك الخاص' : 'سعر الجملة'}
                            </div>
                          </div>
                        )}
                      </td>
                      <td data-label="سعر الكرتونة" className="num muted">{product.carton_price === null ? '—' : money(product.carton_price)}</td>
                      <td data-label="المتاح">{product.is_out ? <span className="chip chip-out">خلص</span> : <span className="chip chip-ok">{qty(product.available)} {product.base_unit === 'gram' ? 'جرام' : 'قطعة'}</span>}</td>
                      <td data-label="الكمية">
                        <div>
                          <div className={`qty-box ${product.is_out ? 'is-out' : ''}`}>
                            <input
                              type="number"
                              min="0"
                              max={maxFor(product)}
                              step={product.unit === 'kilo' ? '0.25' : '1'}
                              value={cart[product.id] ?? ''}
                              onChange={(event) => {
                                const entered = Number(event.target.value);
                                const capped = Number.isFinite(entered) ? Math.min(entered, maxFor(product)) : 0;
                                setCart({ ...cart, [product.id]: capped });
                              }}
                              disabled={product.is_out}
                            />
                            <span className="qty-unit">{product.unit_label}</span>
                          </div>
                          <div className="qty-hint">
                            {product.is_out ? 'خلص — مش متاح طلب' : `الحد ${qty(maxFor(product))} ${product.unit_label}`}
                          </div>
                        </div>
                      </td>
                    </tr>
                  ))}
                  {products.length === 0 && <tr><td colSpan={5} className="spinner">مفيش أصناف.</td></tr>}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}

      {tab === 'orders' && (
        <div className="card">
          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>رقم الأوردر</th><th>التاريخ</th><th>الإجمالي</th><th>الحالة</th></tr>
              </thead>
              <tbody>
                {orders.length === 0 && <tr><td colSpan={4} className="spinner">مفيش أوردرات لسه.</td></tr>}
                {orders.map((order) => (
                  <tr key={order.id}>
                    <td className="num">{order.number}</td>
                    <td className="muted">{new Date(order.created_at).toLocaleDateString('ar-EG')}</td>
                    <td className="num">{money(order.total)}</td>
                    <td><span className="chip chip-neutral">{order.status}</span></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {tab === 'statement' && statement && (
        <div className="card">
          <div className="card-head">
            <h2 className="card-title">كشف الحساب</h2>
            <span className="muted">الرصيد: <b style={{ color: 'var(--text)' }}>{money(statement.balance)}</b></span>
          </div>
          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>التاريخ</th><th>البيان</th><th>عليه</th><th>له</th><th>الرصيد</th></tr>
              </thead>
              <tbody>
                {statement.lines.length === 0 && <tr><td colSpan={5} className="spinner">مفيش حركات.</td></tr>}
                {statement.lines.map((line: any, index: number) => (
                  <tr key={index}>
                    <td className="muted">{line.date}</td>
                    <td>{line.note ?? line.order_number ?? line.type}</td>
                    <td className="num">{line.debit ? money(line.debit) : '—'}</td>
                    <td className="num">{line.credit ? money(line.credit) : '—'}</td>
                    <td className="num">{money(line.balance)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </div>
  );
}
