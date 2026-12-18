import { useEffect, useState } from 'react';
import { storeApi } from './api';
import { arMoney, arNum } from '../format';
import type { TrackedOrder } from './types';
import { Footer, Header, MobileTabBar, formatMoney, go } from './parts';
import { IconCheck, IconReceipt } from './icons';
import { readOrders, readProfile, type SavedOrder } from './profile';

const STEPS: { key: string; label: string }[] = [
  { key: 'new', label: 'اتسجل' },
  { key: 'accepted', label: 'اتأكد' },
  { key: 'preparing', label: 'قيد التجهيز' },
  { key: 'out_for_delivery', label: 'خرج للتوصيل' },
  { key: 'delivered', label: 'اتسلّم' },
];

export default function Orders() {
  const [number, setNumber] = useState('');
  const [phone, setPhone] = useState(readProfile().phone);
  const [order, setOrder] = useState<TrackedOrder | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [saved, setSaved] = useState<SavedOrder[]>([]);

  useEffect(() => setSaved(readOrders()), []);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    setOrder(null);
    try {
      const result = await storeApi.track(number.trim(), phone.trim());
      setOrder(result.order);
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'مش قادر أجيب الأوردر.');
    } finally {
      setBusy(false);
    }
  }

  const stepIndex = order ? STEPS.findIndex((step) => step.key === order.status) : -1;

  return (
    <>
      <Header />

      <div className="store-container" style={{ paddingBottom: 'var(--sp-16)' }}>
        <nav className="s-breadcrumb" aria-label="مسار">
          <a href="/store" onClick={(event) => { event.preventDefault(); go('/store'); }}>الرئيسية</a>
          <span>/</span>
          <span>طلباتي</span>
        </nav>

        <div className="store-section-head" style={{ marginBottom: 'var(--sp-6)' }}>
          <div>
            <span className="store-eyebrow">متابعة الطلب</span>
            <h1 style={{ fontSize: 'var(--fs-h1)' }}>طلباتي</h1>
            <p className="s-results-count" style={{ marginTop: 'var(--sp-2)' }}>
              اكتب رقم الأوردر والموبايل اللي طلبت بيه.
            </p>
            <p className="s-note" style={{ marginTop: 'var(--sp-2)' }}>
              قايمة «طلبات على الجهاز ده» محفوظة على المتصفح ده بس — لو فتحت من تليفون تاني، اكتب رقم الأوردر والموبايل.
            </p>
          </div>
        </div>

        <form onSubmit={submit} className="s-cta" style={{ gridTemplateColumns: '1fr', maxWidth: 620 }}>
          <div className="s-field">
            <label htmlFor="order-number">رقم الأوردر</label>
            <input id="order-number" value={number} onChange={(event) => setNumber(event.target.value)} placeholder="SO-٢٦١٢١٨-٠٠٠٠١" required />
          </div>
          <div className="s-field">
            <label htmlFor="order-phone">الموبايل</label>
            <input id="order-phone" value={phone} onChange={(event) => setPhone(event.target.value)} inputMode="tel" required />
          </div>
          <button className="s-btn s-btn--primary" type="submit" disabled={busy}>
            {busy ? 'بندوّر…' : 'اعرض الطلب'}
          </button>
          {error && <p className="s-note" style={{ color: 'var(--c-danger-500)' }}>{error}</p>}
        </form>

        {order && (
          <div className="s-cta" style={{ gridTemplateColumns: '1fr', marginTop: 'var(--sp-6)' }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 'var(--sp-3)', flexWrap: 'wrap' }}>
              <h2 style={{ fontSize: 'var(--fs-h2)' }}>أوردر {order.number}</h2>
              <span className={`s-chip ${order.status === 'cancelled' ? 's-chip--out' : 's-chip--in'}`}>
                {order.status === 'cancelled' ? 'ملغي' : STEPS[stepIndex]?.label ?? order.status}
              </span>
              {order.confirmation?.required && order.confirmation.status === 'pending' ? (
                <p className="s-note">مستني تأكيد مننا قبل الشحن — بنكلمك على الرقم اللي كتبته.</p>
              ) : null}
              {order.deposit ? (
                <p className="s-note">
                  حجز مناسبة — مقدم {order.deposit.percent}٪ بنتفق عليه قبل التنفيذ.
                </p>
              ) : null}
            </div>

            {order.status !== 'cancelled' && (
              <ol style={{ display: 'grid', gap: 'var(--sp-2)' }}>
                {STEPS.map((step, index) => (
                  <li key={step.key} style={{ display: 'flex', gap: 'var(--sp-2)', alignItems: 'center', color: index <= stepIndex ? 'var(--s-ink)' : 'var(--s-ink-muted)' }}>
                    <IconCheck size={16} />
                    {step.label}
                  </li>
                ))}
              </ol>
            )}

            <ul style={{ display: 'grid', gap: 'var(--sp-2)' }}>
              {order.items.map((item, index) => (
                <li key={index} style={{ display: 'flex', justifyContent: 'space-between', gap: 'var(--sp-3)', fontSize: 'var(--fs-sm)' }}>
                  <span>{item.name} — {arNum(item.quantity_base, 0)}</span>
                  <span>{formatMoney(item.line_total)}</span>
                </li>
              ))}
            </ul>

            <div className="s-total-row s-total-row--strong">
              <span>الإجمالي</span>
              <span>{formatMoney(order.total)}</span>
            </div>

            {order.invoice && (
              <p className="s-note">
                الفاتورة {order.invoice.number}
                {order.invoice.url && <> — <a className="store-link" href={order.invoice.url}>تحميل</a></>}
              </p>
            )}
          </div>
        )}

        {saved.length > 0 && (
          <div style={{ marginTop: 'var(--sp-8)' }}>
            <div className="store-section-head" style={{ marginBottom: 'var(--sp-3)' }}>
              <h2 style={{ fontSize: 'var(--fs-h3)' }}>طلبات على الجهاز ده</h2>
            </div>
            <ul style={{ display: 'grid', gap: 'var(--sp-2)' }}>
              {saved.map((item) => (
                <li key={item.number}>
                  <button
                    type="button"
                    className="s-unit"
                    onClick={() => { setNumber(item.number); setOrder(null); setError(null); }}
                  >
                    <span className="s-unit__label"><IconReceipt size={16} /> {item.number}</span>
                    <span className="s-unit__price">{arMoney(item.total)}</span>
                  </button>
                </li>
              ))}
            </ul>
          </div>
        )}
      </div>

      <Footer />
      <MobileTabBar />
    </>
  );
}
