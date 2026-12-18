import { useEffect, useState } from 'react';
import { imageUrl, storeApi } from './api';
import { useCart } from './cart';
import { readProfile, saveOrder } from './profile';
import { Footer, formatMoney, go, Header, MobileTabBar } from './parts';
import { arNum } from '../format';
import type { DeliveryZone, PaymentMethod } from './types';

/** /store/checkout — the form and the confirmation, on their own page. */
export default function CheckoutPage() {
  const { lines, total, clear, count } = useCart();
  const saved = readProfile();
  const [name, setName] = useState(saved.name);
  const [phone, setPhone] = useState(saved.phone);
  const [address, setAddress] = useState(saved.address);
  const [notes, setNotes] = useState('');
  const [sending, setSending] = useState(false);
  const [zones, setZones] = useState<DeliveryZone[]>([]);
  const [methods, setMethods] = useState<PaymentMethod[]>([]);
  const [zoneId, setZoneId] = useState<number | null>(null);
  const [method, setMethod] = useState('cash');
  const [occasion, setOccasion] = useState(false);
  const [done, setDone] = useState<{
    number: string;
    message: string;
    confirmation?: { required: boolean; channel: string | null; status: string };
    deposit?: { percent: number; status: string; arrangement: string } | null;
  } | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    storeApi.deliveryZones().then((result) => setZones(result.zones)).catch(() => setZones([]));
    storeApi.paymentMethods().then((result) => setMethods(result.methods)).catch(() => setMethods([]));
  }, []);

  const zone = zones.find((item) => item.id === zoneId) ?? null;
  const freeOver = zone?.free_over ?? null;
  const isFree = freeOver !== null && total >= freeOver;
  const shipping = zone ? (isFree ? 0 : zone.fee) : 0;
  const shortfall = zone ? Math.max(0, zone.min_order - total) : 0;
  const grandTotal = total + shipping;

  async function submit(event: React.FormEvent) {
    event.preventDefault();

    if (!zoneId) {
      setError('اختار منطقة التوصيل الأول عشان تعرف الشحن قبل ما تأكد.');
      return;
    }

    setSending(true);
    setError(null);

    try {
      const result = await storeApi.placeOrder({
        customer_name: name,
        phone,
        address,
        notes,
        shipping_zone_id: zoneId,
        payment_method: method,
        is_occasion: occasion,
        items: lines.map((line) => ({ product_id: line.product_id, unit: line.unit, quantity: line.quantity })),
      });
      saveOrder({ number: result.order.number, total: result.order.total, at: new Date().toISOString() });
      setDone({
        number: result.order.number,
        message: result.message,
        confirmation: result.order.confirmation,
        deposit: result.order.deposit,
      });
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

            {done.deposit ? (
              <div className="s-receipt__ask">
                <span>حجز مناسبة — مقدم {arNum(done.deposit.percent, 0)}٪</span>
                <span className="s-note">بنكلمك نتفق على المقدم وطريقته، والحجز بيتم بعد الاتفاق.</span>
              </div>
            ) : null}

            <ol className="s-receipt__steps">
              <li><span>١</span> بنأكد الأوردر معاك قبل الشحن — العنوان ووقت التسليم.</li>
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
          <p className="s-mast__sub">{arNum(lines.length, 0)} صنف · {arNum(count, 0)} قطعة · {formatMoney(total)} قبل الشحن</p>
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
              <label htmlFor="co-phone">الموبايل</label>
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

            <h2 className="s-checkout__title">التوصيل</h2>
            <div className="s-zones" role="radiogroup" aria-label="منطقة التوصيل">
              {zones.map((item) => (
                <label key={item.id} className={'s-zone' + (zoneId === item.id ? ' is-on' : '')}>
                  <input
                    type="radio"
                    name="zone"
                    value={item.id}
                    checked={zoneId === item.id}
                    onChange={() => setZoneId(item.id)}
                  />
                  <span className="s-zone__name">{item.name}</span>
                  <span className="s-zone__fee">{formatMoney(item.fee)}</span>
                  <span className="s-zone__meta">
                    {item.free_over !== null ? `مجاني فوق ${formatMoney(item.free_over)}` : 'بدون شحن مجاني'}
                    {' · '}
                    الحد {formatMoney(item.min_order)}
                  </span>
                  {item.delivery_time ? <span className="s-zone__time">{item.delivery_time}</span> : null}
                </label>
              ))}
            </div>
            <p className="s-note">
              الشحن بيظهر على الطلب قبل التأكيد، ومجاني لما توصل للحد اللي فوق. موعد التوصيل بيتأكد معاك قبل الشحن.
            </p>
            {zone && shortfall > 0 ? (
              <p className="s-note s-note--danger">
                الحد الأدنى لـ«{zone.name}» {formatMoney(zone.min_order)} — ناقصك {formatMoney(shortfall)}.
              </p>
            ) : null}

            <h2 className="s-checkout__title">الدفع</h2>
            {methods.length > 1 ? (
              <div className="s-pay" role="radiogroup" aria-label="طريقة الدفع">
                {methods.map((item) => (
                  <label
                    key={item.key}
                    className={
                      's-pay__card'
                      + (method === item.key ? ' is-on' : '')
                      + (item.available ? '' : ' is-off')
                    }
                  >
                    <input
                      type="radio"
                      name="method"
                      value={item.key}
                      checked={method === item.key}
                      disabled={!item.available}
                      onChange={() => setMethod(item.key)}
                    />
                    <span className="s-pay__label">{item.label}</span>
                    <span className={'s-pay__number' + (item.number ? '' : ' s-pay__number--plain')} dir={item.number ? 'ltr' : undefined}>
                      {item.key === 'cash'
                        ? 'بتدفع للمندوب عند التسليم'
                        : (item.number ?? 'الرقم لسه ماوصلناش')}
                    </span>
                  </label>
                ))}
              </div>
            ) : (
              <p className="s-pay__single">
                <strong>{methods[0]?.label ?? 'الدفع عند الاستلام'}</strong>
                <span className="s-note">بتدفع للمندوب وقت التسليم — مفيش دفع أونلاين.</span>
              </p>
            )}
            <p className="s-note">
              بنأكد الأوردر معاك قبل الشحن، عشان مانبعتش حاجة لعنوان غلط.
            </p>

            <label className="s-check s-occasion">
              <input type="checkbox" checked={occasion} onChange={(event) => setOccasion(event.target.checked)} />
              <span>
                <strong>أوردر مناسبة أو حفل</strong>
                <span className="s-note">بيتحجز بمقدم ٢٥٪ بنتفق عليه معاك، وبنأكده قبل التنفيذ.</span>
              </span>
            </label>

            {error && <p className="s-note s-note--danger">{error}</p>}

            <button
              className="s-btn s-btn--gold s-btn--lg s-btn--block"
              type="submit"
              disabled={sending || !zoneId || shortfall > 0}
            >
              {sending ? 'بنأكد الأوردر…' : `أكّد الأوردر — ${formatMoney(grandTotal)}`}
            </button>
            <p className="s-note">
              الفاتورة الضريبية بتصدر من نظام الحسابات، مش من المتجر.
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

            <div className="s-total-row">
              <span>المنتجات</span>
              <span>{formatMoney(total)}</span>
            </div>
            <div className="s-total-row">
              <span>الشحن{zone ? ` — ${zone.name}` : ''}</span>
              <span>{zone ? (isFree ? 'مجاني' : formatMoney(shipping)) : 'اختار المنطقة'}</span>
            </div>
            {occasion ? (
              <div className="s-total-row">
                <span>مقدم الحجز (٢٥٪)</span>
                <span className="s-note">بيتفق عليه معاك</span>
              </div>
            ) : null}
            <div className="s-total-row s-total-row--strong">
              <span>الإجمالي</span>
              <span>{formatMoney(grandTotal)}</span>
            </div>
            <p className="s-note">
              {zone
                ? `الشحن بيتحسب على «${zone.name}» — ${isFree ? 'مجاني على الطلب ده' : formatMoney(shipping)}.`
                : 'اختار منطقتك فوق وهتشوف الشحن قبل ما تأكد — مش بعد كده.'}
            </p>
          </aside>
        </form>
      </div>

      <Footer />
      <MobileTabBar />
    </>
  );
}
