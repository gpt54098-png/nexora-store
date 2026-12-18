import { useEffect, useMemo, useState } from 'react';
import { imageUrl, storeApi } from './api';
import { useCart } from './cart';
import type { Product, UnitOption } from './types';
import { Footer, formatMoney, go, Header, MobileTabBar, ProductCard } from './parts';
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

        <div className="s-product" style={{ paddingBottom: 'var(--sp-12)' }}>
          <div className="s-gallery">
            <div className="s-gallery__main">
              {image && <img src={image} alt={product.name} />}
            </div>
            {gallery.length > 1 && (
              <div className="s-gallery__thumbs">
                {gallery.map((path, index) => (
                  <button
                    key={path + index}
                    type="button"
                    className="s-gallery__thumb"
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

          <div className="s-buybox">
            {product.brand && <span className="s-buybox__brand">{product.brand}</span>}
            <h1 className="s-buybox__title">{product.name}</h1>

            <div style={{ display: 'flex', gap: 'var(--sp-2)', alignItems: 'center', flexWrap: 'wrap' }}>
              <span className="s-chip s-chip--muted">{product.package_label}</span>
              {product.is_out ? (
                <span className="s-chip s-chip--out">خلص حاليًا</span>
              ) : (
                <span className="s-chip s-chip--in">متاح — {availability(product)}</span>
              )}
            </div>

            <div className="s-buybox__price">
              <span className="s-price">{formatMoney(price)}</span>
              <span>{selected?.label ?? ''}</span>
            </div>

            {product.description && <p className="s-buybox__desc">{product.description}</p>}

            <hr className="s-divider" />

            <div className="s-units" role="group" aria-label="اختيار الوحدة">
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

            <div className="s-buybar">
              {isGram ? (
                <div className="s-field" style={{ maxWidth: 200 }}>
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
                <div className="s-stepper">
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
                className="s-btn s-btn--primary s-btn--lg"
                type="button"
                disabled={product.is_out || !selected || selected.price === null}
                onClick={() => {
                  if (!selected) return;
                  add({
                    product_id: product.id,
                    name: product.name,
                    image: product.image_path,
                    unit: selected.unit,
                    unit_label: selected.label,
                    quantity: taken,
                    price: selected.price ?? 0,
                  });
                }}
              >
                {product.is_out ? 'خلص حاليًا' : `أضف للسلة — ${formatMoney(lineTotal)}`}
              </button>
            </div>

            <ul className="s-cta__points" style={{ marginTop: 'var(--sp-2)' }}>
              <li><IconTruck size={16} /> توصيل نفس اليوم داخل القاهرة، وباقي المحافظات ٤٨ ساعة</li>
              <li><IconCheck size={16} /> الدفع عند الاستلام أو محفظة إلكترونية</li>
              <li><IconCheck size={16} /> الفاتورة الضريبية بتصدر من نظام الحسابات</li>
            </ul>
          </div>
        </div>
      </div>

      {related.length > 0 && (
        <section className="store-section store-section--tight">
          <div className="store-container">
            <div className="store-section-head">
              <div>
                <span className="store-eyebrow">مع بعض</span>
                <h2>منتجات مرتبطة</h2>
              </div>
            </div>
            <div className="s-grid">
              {related.map((item) => <ProductCard key={item.id} product={item} />)}
            </div>
          </div>
        </section>
      )}

      <Footer />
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
