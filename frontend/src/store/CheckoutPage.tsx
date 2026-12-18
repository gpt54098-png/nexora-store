import { useState } from 'react';
import { imageUrl, storeApi } from './api';
import { useCart } from './cart';
import { readProfile, saveOrder } from './profile';
import { Footer, formatMoney, go, Header, MobileTabBar } from './parts';
import { arNum } from '../format';
import { IconCheck } from './icons';

/** /store/checkout — the form and the confirmation, on their own page. */
export default function CheckoutPage() {
  const { lines, total, clear, count } = useCart();
  const saved = readProfile();
  const [name, setName] = useState(saved.name);
  const [phone, setPhone] = useState(saved.phone);
  const [address, setAddress] = useState(saved.address);
  const [notes, setNotes] = useState('');
  const [sending, setSending] = useState(false);
  const [done, setDone] = useState<{ number: string; message: string } | null>(null);
  const [error, setError] = useState<string | null>(null);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setSending(true);
    setError(null);
    try {
      const result = await storeApi.placeOrder({
        customer_name: name,
        phone,
        address,
        items: lines.map((line) => ({ product_id: line.product_id, unit: line.unit, quantity: line.quantity })),
      });
      saveOrder({ number: result.order.number, total: result.order.total, at: new Date().toISOString() });
      setDone({ number: result.order.number, message: result.message });
      clear();
    } catch (caught) {
      setError(caught instanceof Error ? caught.message : 'حصل خطأ، جرّب تاني.');
    } finally {
      setSending(false);
    }
  }

  if (done) {
    return (
      <>
        <Header />
        <section className="s-mast s-mast--tight">
          <div className="store-container">
            <span className="s-hero__eyebrow">تم</span>
            <h1 className="s-mast__title">استلمنا طلبك</h1>
            <p className="s-mast__sub">{done.message}</p>
          </div>
        </section>

        <div className="store-container">
          <div className="s-receipt">
            <span className="s-receipt__label">رقم الأوردر</span>
            <span className="s-receipt__number" dir="ltr">{done.number}</span>
            <ol className="s-receipt__steps">
              <li><span>١</span> هنكلمك على واتساب لتأكيد العنوان ووقت التسليم.</li>
              <li><span>٢</span> المخزون بيتخصم وقت تأكيد الأوردر، ولو حاجة خلصت بنبلّغك قبل الشحن.</li>
              <li><span>٣</span> الفاتورة الضريبية بتصدر من نظام الحسابات وبتوصلك مع الطلب.</li>
            </ol>
            <div style={{ display: 'flex', gap: 'var(--sp-3)', flexWrap: 'wrap' }}>
              <button className="s-btn s-btn--gold s-btn--lg" type="button" onClick={() => go('/store/orders')}>طلباتي</button>
              <button className="s-btn s-btn--ghost s-btn--lg" type="button" onClick={() => go('/store/catalog')}>كمّل تسوّق</button>
            </div>
          </div>
        </div>
        <Footer />
        <MobileTabBar />
      </>
    );
  }

  if (lines.length === 0) {
    return (
      <>
        <Header />
        <div className="store-container store-section">
          <div className="s-cart-empty">
            <h2 className="s-display">مفيش حاجة للدفع</h2>
            <p className="s-note">السلة فاضية — اختار حاجة من الكتالوج الأول.</p>
            <button className="s-btn s-btn--gold s-btn--lg" type="button" onClick={() => go('/store/catalog')}>
              اتفرج على الكتالوج
            </button>
          </div>
        </div>
        <Footer />
      </>
    );
  }

  return (
    <>
      <Header />

      <section className="s-mast s-mast--tight">
        <div className="store-container">
          <span className="s-hero__eyebrow">الدفع</span>
          <h1 className="s-mast__title">بيانات التسليم</h1>
          <p className="s-mast__sub">{arNum(count, 0)} سطر · {formatMoney(total)} قبل الشحن</p>
        </div>
      </section>

      <div className="store-container">
        <form className="s-checkout" onSubmit={submit}>
          <div className="s-checkout__form">
            <h2 className="s-checkout__title">مين بيستلم؟</h2>
            <div className="s-field">
              <label htmlFor="co-name">الاسم</label>
              <input id="co-name" value={name} onChange={(event) => setName(event.target.value)} autoComplete="name" required />
            </div>
            <div className="s-field">
              <label htmlFor="co-phone">الموبايل (واتساب)</label>
              <input id="co-phone" value={phone} onChange={(event) => setPhone(event.target.value)} inputMode="tel" autoComplete="tel" required />
            </div>
            <div className="s-field">
              <label htmlFor="co-address">العنوان بالتفصيل</label>
              <textarea id="co-address" value={address} onChange={(event) => setAddress(event.target.value)} rows={3} autoComplete="street-address" required />
            </div>
            <div className="s-field">
              <label htmlFor="co-notes">ملاحظات (اختياري)</label>
              <textarea id="co-notes" value={notes} onChange={(event) => setNotes(event.target.value)} rows={2} placeholder="وقت التسليم المناسب، علامة مميزة، تغليف هدية…" />
            </div>

            {error && <p className="s-note s-note--danger">{error}</p>}

            <button className="s-btn s-btn--gold s-btn--lg s-btn--block" type="submit" disabled={sending}>
              {sending ? 'بنأكد الأوردر…' : `أكّد الأوردر — ${formatMoney(total)}`}
            </button>
            <p className="s-note">
              الدفع عند الاستلام أو محفظة إلكترونية. الفاتورة الضريبية بتصدر من نظام الحسابات، مش من المتجر.
            </p>
          </div>

          <aside className="s-checkout__summary">
            <h2 className="s-checkout__title">الطلب</h2>
            <ul className="s-checkout__lines">
              {lines.map((line) => (
                <li key={line.key}>
                  {line.image ? <img src={imageUrl(line.image) ?? ''} alt="" /> : <span />}
                  <div>
                    <span className="s-checkout__line-name">{line.name}</span>
                    <span className="s-checkout__line-meta">{line.unit_label} × {arNum(line.quantity, 0)}</span>
                  </div>
                  <span className="s-checkout__line-price">{formatMoney(line.price * line.quantity)}</span>
                </li>
              ))}
            </ul>
            <div className="s-total-row s-total-row--strong">
              <span>الإجمالي</span>
              <span>{formatMoney(total)}</span>
            </div>
            <p className="s-note">الشحن يتحدد حسب المنطقة ويتأكد على واتساب.</p>
          </aside>
        </form>
      </div>

      <Footer />
      <MobileTabBar />
    </>
  );
}
