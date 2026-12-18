import { useEffect, useState } from 'react';
import { api, type Order, type StockRow } from '../api';
import { money, orderWhatsappText, STATUS_LABELS, whatsappLink, num } from '../format';

const NEXT: Record<string, { status: string; label: string } | undefined> = {
  new: { status: 'accepted', label: 'قبول' },
  accepted: { status: 'preparing', label: 'تجهيز' },
  preparing: { status: 'out_for_delivery', label: 'خرج للتوصيل' },
  out_for_delivery: { status: 'delivered', label: 'تم التسليم' },
};

export default function Orders() {
  const [orders, setOrders] = useState<Order[]>([]);
  const [stock, setStock] = useState<StockRow[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [form, setForm] = useState({ customer_name: '', phone: '', address: '', product_id: '', unit: 'piece', quantity: '1' });

  async function load() {
    const [list, stockList] = await Promise.all([api.orders(), api.stock()]);
    setOrders(list.data);
    setStock(stockList.items);
  }

  useEffect(() => {
    void load();
  }, []);

  const selected = stock.find((row) => String(row.id) === form.product_id);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    setSaved(null);
    try {
      const result = await api.createOrder({
        channel: 'online',
        customer_name: form.customer_name,
        phone: form.phone,
        address: form.address || null,
        payment_method: 'cash',
        items: [{ product_id: Number(form.product_id), unit: form.unit, quantity: Number(form.quantity) }],
      });
      setSaved(
        `اتسجل أوردر ${result.order.number} بإجمالي ${money(result.order.total)}، والمخزون اتخصم. ` +
          'تقدر تبعتله رسالة واتساب من الزرار في آخر السطر.',
      );
      setForm({ customer_name: '', phone: '', address: '', product_id: '', unit: 'piece', quantity: '1' });
      await load();
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : 'مش قادر أسجل الأوردر.');
    } finally {
      setBusy(false);
    }
  }

  async function advance(order: Order) {
    const next = NEXT[order.status];
    if (!next) return;
    await api.setOrderStatus(order.id, next.status);
    await load();
  }

  async function cancel(order: Order) {
    await api.cancelOrder(order.id, 'إلغاء من الداشبورد');
    await load();
  }

  return (
    <>
      <div className="page-head">
        <div>
          <h1 className="page-title">الأوردرات</h1>
          <p className="page-sub">جديد → مقبول → تجهيز → خروج → تم. الإلغاء بيرجّع المخزون تلقائيًا.</p>
        </div>
      </div>

      {error && <div className="alert alert-error">{error}</div>}
      {saved && <div className="alert alert-ok">{saved}</div>}

      <form className="card form-card" onSubmit={submit} style={{ marginBottom: 18 }}>
        <h2 className="card-title" style={{ marginBottom: 14 }}>أوردر جديد</h2>
        <div className="grid-3">
          <div className="field">
            <label>اسم العميل *</label>
            <input value={form.customer_name} onChange={(event) => setForm({ ...form, customer_name: event.target.value })} required />
          </div>
          <div className="field">
            <label>الموبايل *</label>
            <input value={form.phone} onChange={(event) => setForm({ ...form, phone: event.target.value })} required />
          </div>
          <div className="field">
            <label>العنوان</label>
            <input value={form.address} onChange={(event) => setForm({ ...form, address: event.target.value })} />
          </div>
        </div>

        <div className="grid-3" style={{ marginTop: 14 }}>
          <div className="field">
            <label>الصنف *</label>
            <select
              value={form.product_id}
              onChange={(event) => {
                const row = stock.find((item) => String(item.id) === event.target.value);
                setForm({ ...form, product_id: event.target.value, unit: row?.sale_mode === 'weight' ? 'kilo' : 'piece' });
              }}
              required
            >
              <option value="">اختر صنف</option>
              {stock.map((row) => (
                <option key={row.id} value={row.id}>
                  {row.name} — متاح {num(row.quantity)} {row.base_unit === 'gram' ? 'جرام' : 'قطعة'}
                </option>
              ))}
            </select>
          </div>
          <div className="field">
            <label>الوحدة</label>
            <select value={form.unit} onChange={(event) => setForm({ ...form, unit: event.target.value })}>
              {selected?.sale_mode === 'weight' ? (
                <>
                  <option value="kilo">كيلو</option>
                  <option value="half">نص كيلو</option>
                  <option value="quarter">ربع كيلو</option>
                  <option value="gram">وزن حر (جرام)</option>
                  <option value="box">بوكس</option>
                  <option value="carton">كرتونة</option>
                </>
              ) : (
                <>
                  <option value="piece">قطعة</option>
                  <option value="box">بوكس</option>
                  <option value="carton">كرتونة</option>
                </>
              )}
            </select>
          </div>
          <div className="field">
            <label>الكمية *</label>
            <input type="number" min="0.001" step="0.25" value={form.quantity} onChange={(event) => setForm({ ...form, quantity: event.target.value })} required />
          </div>
        </div>

        <div style={{ marginTop: 16 }}>
          <button className="btn btn-primary" disabled={busy} type="submit">{busy ? 'جارٍ التسجيل…' : 'تسجيل الأوردر'}</button>
        </div>
      </form>

      <div className="card">
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>رقم الأوردر</th>
                <th>العميل</th>
                <th className="hide-sm">التاريخ</th>
                <th>الإجمالي</th>
                <th>الحالة</th>
                <th>إجراء</th>
              </tr>
            </thead>
            <tbody>
              {orders.length === 0 && (
                <tr><td colSpan={6} style={{ textAlign: 'center', padding: 30, color: 'var(--muted)' }}>مفيش أوردرات لسه.</td></tr>
              )}
              {orders.map((order) => (
                <tr key={order.id}>
                  <td className="num">{order.number}</td>
                  <td>
                    <div style={{ fontWeight: 600 }}>{order.customer_name}</div>
                    <div className="pill-mode">{order.phone}</div>
                  </td>
                  <td className="hide-sm muted">{new Date(order.created_at).toLocaleString('ar-EG')}</td>
                  <td className="num">{money(order.total)}</td>
                  <td>
                    <span className={`chip ${order.status === 'cancelled' ? 'chip-out' : order.status === 'delivered' ? 'chip-ok' : 'chip-neutral'}`}>
                      {STATUS_LABELS[order.status] ?? order.status}
                    </span>
                  </td>
                  <td>
                    <div className="row-actions">
                      {NEXT[order.status] && (
                        <button className="btn btn-sm" onClick={() => void advance(order)}>{NEXT[order.status]!.label}</button>
                      )}
                      <a
                        className="btn btn-sm"
                        style={{ textDecoration: 'none' }}
                        href={whatsappLink(order.phone, orderWhatsappText(order))}
                        target="_blank"
                        rel="noreferrer"
                      >
                        واتساب
                      </a>
                      {order.status !== 'cancelled' && order.status !== 'delivered' && (
                        <button className="btn btn-sm btn-danger" onClick={() => void cancel(order)}>إلغاء</button>
                      )}
                    </div>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </>
  );
}
