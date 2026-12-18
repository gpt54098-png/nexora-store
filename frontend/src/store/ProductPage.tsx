import { useEffect, useMemo, useRef, useState } from 'react';
import { imageUrl, storeApi } from './api';
import { useCart } from './cart';
import type { Product, UnitOption } from './types';
import { Footer, formatMoney, go, Header, MobileTabBar, ProductCard, SectionLink } from './parts';
import { arNum } from '../format';
import { IconCheck, IconMinus, IconPlus, IconTruck } from './icons';

export default function ProductPage({ id }: { id: number }) {
  const [product, setProduct] = useState<Product | null>(null);
  const [related, setRelated] = useState<Product[]>([]);
  const [unit, setUnit] = useState<string>('');
  const [quantity, setQuantity] = useState(1);
  const [grams, setGrams] = useState(250);
  const [shot, setShot] = useState(0);
  const [error, setError] = useState(false);
  const { add } = useCart();
  const [barOn, setBarOn] = useState(false);
  const buyRef = useRef<HTMLDivElement | null>(null);

  useEffect(() => {
    const node = buyRef.current;
    if (!node || typeof IntersectionObserver === 'undefined') return;
    const observer = new IntersectionObserver(([entry]) => setBarOn(!entry.isIntersecting));
    observer.observe(node);
    return () => observer.disconnect();
  }, [product]);

  useEffect(() => {
    setError(false);
    setProduct(null);
    storeApi
      .product(id)
      .then((result) => {
        setProduct(result.product);
        setShot(0);
        const options = optionsFor(result.product);
        setUnit(options[0]?.unit ?? 'piece');
        setQuantity(1);
        storeApi
          .products({ category_id: result.product.category_id ?? undefined })
          .then((list) => setRelated(list.data.filter((item) => item.id !== result.product.id).slice(0, 4)))
          .catch(() => setRelated([]));
      })
      .catch(() => setError(true));
  }, [id]);

  const options = useMemo(() => (product ? optionsFor(product) : []), [product]);
  const selected = options.find((option) => option.unit === unit) ?? options[0];
  const isGram = selected?.unit === 'gram';
  const taken = isGram ? grams : quantity;
  const lineTotal = (selected?.price ?? 0) * taken;

  const addToCart = () => {
    if (!selected || !product) return;
    add({
      product_id: product.id,
      name: product.name,
      image: product.image_path,
      unit: selected.unit,
      unit_label: selected.label,
      quantity: taken,
      price: selected.price ?? 0,
    });
  };

  if (error) {
    return (
      <>
        <Header />
        <div className="store-container store-section">
          <div className="s-empty">
            <p>المنتج ده مش موجود.</p>
            <a className="s-btn s-btn--ghost" style={{ marginTop: 'var(--sp-4)' }} href="/store/catalog" onClick={(event) => { event.preventDefault(); go('/store/catalog'); }}>
              رجوع للكتالوج
            </a>
          </div>
        </div>
        <Footer />
      </>
    );
  }

  if (!product) {
    return (
      <>
        <Header />
        <div className="store-container store-section">
          <p className="s-note">بنجهّز المنتج…</p>
        </div>
      </>
    );
  }

  const gallery = (product.images && product.images.length ? product.images : [product.image_path]).filter(Boolean) as string[];
  const image = imageUrl(gallery[shot] ?? product.image_path);
  const price = selected?.price ?? product.retail_price ?? 0;

  return (
    <>
      <Header />

      <div className="store-container">
        <nav className="s-breadcrumb" aria-label="مسار">
          <a href="/store" onClick={(event) => { event.preventDefault(); go('/store'); }}>الرئيسية</a>
          <span>/</span>
          <a href="/store/catalog" onClick={(event) => { event.preventDefault(); go('/store/catalog'); }}>الكتالوج</a>
          <span>/</span>
          <span>{product.name}</span>
        </nav>

        <div className="s-pdp">
          <div className="s-pdp__media">
            <div className="s-pdp__frame">
              {image && <img src={image} alt={product.name} />}
              {product.is_out && <span className="s-card__flag">خلص</span>}
            </div>
            {gallery.length > 1 && (
              <div className="s-pdp__thumbs">
                {gallery.map((path, index) => (
                  <button
                    key={path + index}
                    type="button"
                    className="s-pdp__thumb"
                    aria-current={index === shot}
                    aria-label={`صورة ${arNum(index + 1, 0)}`}
                    onClick={() => setShot(index)}
                  >
                    <img src={imageUrl(path) ?? ''} alt="" />
                  </button>
                ))}
              </div>
            )}
          </div>

          <div className="s-pdp__info">
            {product.brand && <span className="s-hero__eyebrow s-pdp__brand">{product.brand}</span>}
            <h1 className="s-pdp__title">{product.name}</h1>

            <div className="s-pdp__price-row">
              <span className="s-pdp__price">{formatMoney(price)}</span>
              <span className="s-pdp__price-meta">{selected?.label ?? ''}</span>
            </div>

            <div className="s-pdp__chips">
              <span className="s-chip s-chip--muted">{product.package_label}</span>
              {product.is_out ? (
                <span className="s-chip s-chip--out">خلص حاليًا</span>
              ) : (
                <span className="s-chip s-chip--in">متاح {availability(product)}</span>
              )}
            </div>

            {product.description && <p className="s-pdp__desc">{product.description}</p>}

            <div className="s-units s-units--rows" role="group" aria-label="اختيار الوحدة">
              {options.map((option) => (
                <button
                  key={option.unit}
                  type="button"
                  className="s-unit"
                  aria-pressed={option.unit === unit}
                  onClick={() => setUnit(option.unit)}
                  disabled={option.price === null}
                >
                  <span className="s-unit__label">{option.label}</span>
                  <span className="s-unit__price">{formatMoney(option.price)}</span>
                </button>
              ))}
            </div>

            <div className="s-pdp__buy" ref={buyRef}>
              {isGram ? (
                <div className="s-field s-field--inline">
                  <label htmlFor="grams">الوزن بالجرام</label>
                  <input
                    id="grams"
                    type="number"
                    min={50}
                    step={50}
                    value={grams}
                    onChange={(event) => setGrams(Math.max(50, Number(event.target.value) || 0))}
                  />
                </div>
              ) : (
                <div className="s-stepper s-stepper--lg">
                  <button type="button" onClick={() => setQuantity((value) => Math.max(1, value - 1))} disabled={quantity <= 1} aria-label="تقليل">
                    <IconMinus size={16} />
                  </button>
                  <span>{arNum(quantity, 0)}</span>
                  <button type="button" onClick={() => setQuantity((value) => value + 1)} aria-label="زيادة">
                    <IconPlus size={16} />
                  </button>
                </div>
              )}

              <button
                className="s-btn s-btn--gold s-btn--lg s-pdp__cta"
                type="button"
                disabled={product.is_out || !selected || selected.price === null}
                onClick={addToCart}
              >
                {product.is_out ? 'خلص حاليًا' : `أضف للسلة — ${formatMoney(lineTotal)}`}
              </button>
            </div>

            <ul className="s-pdp__points">
              <li><IconTruck size={16} /> توصيل نفس اليوم داخل القاهرة، وباقي المحافظات ٤٨ ساعة</li>
              <li><IconCheck size={16} /> الدفع عند الاستلام — بتدفع للمندوب وقت التسليم</li>
              <li><IconCheck size={16} /> الفاتورة الضريبية بتصدر من نظام الحسابات</li>
            </ul>
          </div>
        </div>
      </div>

      <section className="s-specs">
        <div className="store-container">
          <div className="s-specs__grid">
            <div className="s-specs__head">
              <span className="s-hero__eyebrow">التفاصيل</span>
              <h2 className="s-display">اللي جوه العلبة</h2>
            </div>
            <dl className="s-specs__list">
              {product.weight_grams ? (
                <div><dt>الوزن الصافي</dt><dd>{arNum(product.weight_grams, 0)} جرام</dd></div>
              ) : null}
              <div><dt>التغليف</dt><dd>{product.package_label}</dd></div>
              <div><dt>وحدة البيع</dt><dd>{product.sale_mode === 'weight' ? 'بالكيلو والجرام' : 'بالقطعة'}</dd></div>
              <div><dt>المتاح</dt><dd>{product.is_out ? 'خلص حاليًا' : availability(product)}</dd></div>
              {product.brand ? <div><dt>البراند</dt><dd>{product.brand}</dd></div> : null}
            </dl>
          </div>
        </div>
      </section>

      {related.length > 0 && (
        <section className="store-section store-section--tight">
          <div className="store-container">
            <div className="s-chapter">
              <span className="s-chapter__num">٠١</span>
              <span className="s-chapter__line" />
              <SectionLink href="/store/catalog">كل المنتجات</SectionLink>
            </div>
            <div className="s-reveal" style={{ marginBottom: 'var(--sp-6)' }}>
              <h2 className="s-display">مع بعض</h2>
            </div>
            <div className="s-index s-index--four">
              {related.map((item) => <ProductCard key={item.id} product={item} />)}
            </div>
          </div>
        </section>
      )}

      <Footer />
      <div className={'s-buybar' + (barOn ? ' is-on' : '')}>
        <div className="s-buybar__meta">
          <span className="s-buybar__price">{formatMoney(lineTotal)}</span>
          <span className="s-buybar__label">{selected?.label ?? ''}</span>
        </div>
        <button
          className="s-btn s-btn--gold s-btn--lg s-buybar__cta"
          type="button"
          disabled={product.is_out || !selected || selected.price === null}
          onClick={addToCart}
        >
          {product.is_out ? 'خلص حاليًا' : 'أضف للسلة'}
        </button>
      </div>

      <MobileTabBar />
    </>
  );
}

function availability(product: Product): string {
  if (product.base_unit === 'piece') return `${arNum(product.available, 0)} قطعة`;
  const grams = product.available;
  return grams >= 1000
    ? `${arNum(grams / 1000, 1)} كيلو`
    : `${arNum(grams, 0)} جرام`;
}

/** Units the customer can buy, with server prices. Box/carton are added when priced. */
function optionsFor(product: Product): UnitOption[] {
  const options: UnitOption[] = [...(product.options ?? [])];

  if (product.box?.price && !options.some((option) => option.unit === 'box')) {
    options.push({
      unit: 'box',
      label: `علبة ${arNum(product.box.quantity, 0)} ${product.sale_mode === 'weight' ? 'جرام' : 'قطعة'}`,
      quantity: product.box.quantity,
      price: product.box.price,
    });
  }

  return options;
}
