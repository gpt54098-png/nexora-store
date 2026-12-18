import { imageUrl } from './api';
import { useCart } from './cart';
import { Footer, formatMoney, go, Header, MobileTabBar } from './parts';
import { arNum } from '../format';
import { IconArrow, IconMinus, IconPlus } from './icons';

/** /store/cart — the full editorial cart page. The drawer stays a quick peek. */
export default function CartPage() {
  const { lines, setQuantity, remove, total, count } = useCart();
  const pieces = lines.reduce((sum, line) => sum + line.quantity, 0);

  return (
    <>
      <Header />

      <section className="s-mast s-mast--tight">
        <div className="store-container">
          <span className="s-hero__eyebrow">السلة</span>
          <h1 className="s-mast__title">اللي اخترته</h1>
          <p className="s-mast__sub">
            {lines.length === 0
              ? 'لسه مفيش حاجة — الكتالوج مستنيك.'
              : `${arNum(lines.length, 0)} صنف · ${arNum(count, 0)} قطعة · ${formatMoney(total)} قبل الشحن`}
          </p>
        </div>
      </section>

      <div className="store-container">
        {lines.length === 0 ? (
          <div className="s-cart-empty">
            <h2 className="s-display">السلة فاضية</h2>
            <p className="s-note" style={{ maxWidth: '44ch' }}>
              اختار من الكتالوج وارجع هنا. السلة محفوظة على الجهاز ده بس.
            </p>
            <button className="s-btn s-btn--gold s-btn--lg" type="button" onClick={() => go('/store/catalog')}>
              اتفرج على الكتالوج
            </button>
          </div>
        ) : (
          <div className="s-cart">
            <div className="s-cart__lines">
              {lines.map((line, index) => (
                <article className="s-cart__line" key={line.key}>
                  <span className="s-cart__index">{arNum(index + 1, 0)}</span>
                  <a
                    className="s-cart__media"
                    href={`/store/product/${line.product_id}`}
                    onClick={(event) => { event.preventDefault(); go(`/store/product/${line.product_id}`); }}
                  >
                    {line.image ? <img src={imageUrl(line.image) ?? ''} alt={line.name} /> : null}
                  </a>
                  <div className="s-cart__body">
                    <h2 className="s-cart__name">
                      <a href={`/store/product/${line.product_id}`} onClick={(event) => { event.preventDefault(); go(`/store/product/${line.product_id}`); }}>
                        {line.name}
                      </a>
                    </h2>
                    <span className="s-cart__meta">{line.unit_label} · {formatMoney(line.price)} للوحدة</span>
                    <div className="s-cart__controls">
                      <div className="s-stepper">
                        <button type="button" onClick={() => setQuantity(line.key, line.quantity - 1)} aria-label={`تقليل ${line.name}`}>
                          <IconMinus size={16} />
                        </button>
                        <span>{arNum(line.quantity, 0)}</span>
                        <button type="button" onClick={() => setQuantity(line.key, line.quantity + 1)} aria-label={`زيادة ${line.name}`}>
                          <IconPlus size={16} />
                        </button>
                      </div>
                      <button className="s-link s-cart__remove" type="button" onClick={() => remove(line.key)}>
                        شيله
                      </button>
                    </div>
                  </div>
                  <span className="s-cart__price">{formatMoney(line.price * line.quantity)}</span>
                </article>
              ))}
            </div>

            <aside className="s-cart__summary">
              <h2 className="s-cart__summary-title">الحساب</h2>
              <div className="s-total-row">
                <span>المنتجات</span>
                <span>{formatMoney(total)}</span>
              </div>
              <div className="s-total-row">
                <span>الشحن</span>
                <span>من {formatMoney(30)} — حسب المنطقة</span>
              </div>
              <div className="s-total-row s-total-row--strong">
                <span>الإجمالي قبل الشحن</span>
                <span>{formatMoney(total)}</span>
              </div>
              <p className="s-note">
                <a
                  href="/store/checkout"
                  onClick={(event) => { event.preventDefault(); go('/store/checkout'); }}
                >
                  شوف جدول التوصيل كامل
                </a>
                {' '}— كل منطقة بشحنها وحدها الأدنى.
              </p>

              <button className="s-btn s-btn--gold s-btn--lg s-btn--block" type="button" onClick={() => go('/store/checkout')}>
                كمّل للدفع <IconArrow size={16} />
              </button>

              <p className="s-note">
                هنكلمك على واتساب لتأكيد العنوان ووقت التسليم قبل الشحن. الدفع عند الاستلام أو محفظة إلكترونية.
              </p>
              <p className="s-note">السلة محفوظة على الجهاز ده بس.</p>
            </aside>
          </div>
        )}
      </div>

      <Footer />
      <MobileTabBar />
    </>
  );
}
