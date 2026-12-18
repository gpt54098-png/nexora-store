import { useEffect, useState } from 'react';
import { storeApi, imageUrl } from './api';
import type { Category, Product } from './types';
import { Footer, formatMoney, go, Header, MobileTabBar, ProductCard, SectionLink, TrustRow, useStoreContact } from './parts';
import { arNum } from '../format';
import { useReveal } from './useReveal';
import { IconArrow, IconCheck } from './icons';

export default function Home() {
  const contact = useStoreContact();
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  useReveal();

  useEffect(() => {
    storeApi.products().then((result) => setProducts(result.data)).catch(() => setProducts([]));
    storeApi.categories().then((result) => setCategories(result.categories)).catch(() => setCategories([]));
  }, []);

  const best = products.slice(0, 5);
  const newest = products.slice(5, 9);
  const cartons = products.filter((product) => product.carton?.price).slice(0, 3);
  const brands = Array.from(new Set(products.map((product) => product.brand).filter((brand): brand is string => Boolean(brand))));

  return (
    <>
      <Header />

      {/* 01 — opening spread */}
      <section className="s-hero s-hero--xl">
        <img className="s-hero__media" src="/demo/hero-dark.jpg" alt="" />
        <div className="store-container">
          <div className="s-hero__content">
            <span className="s-hero__eyebrow">تحميص صغير · كاكاو مختار</span>
            <h1 className="s-hero__title s-hero__title--xl">
              شوكولاتة تُصنع<br className="s-br--mobile" /> <em>لتُتذكّر</em>
            </h1>
            <p className="s-hero__sub">
              ألواح داكنة، برالين، وعلب هدايا — تُقطّع طازجة كل يوم وتوصل لباب البيت. للبيت، وللجملة كمان.
            </p>
            <div className="s-hero__ctas">
              <a className="s-btn s-btn--gold s-btn--lg" href="/store/catalog" onClick={(event) => { event.preventDefault(); go('/store/catalog'); }}>
                اتفرج على الكتالوج
              </a>
              <a className="s-btn s-btn--ghost-light s-btn--lg" href="#wholesale" onClick={(event) => { event.preventDefault(); document.getElementById('wholesale')?.scrollIntoView({ behavior: 'smooth' }); }}>
                حسابي التجاري
              </a>
            </div>
            <TrustRow />
            <span className="s-hero__scroll">
              <span />
              اتفرج تحت
            </span>
          </div>
        </div>
      </section>

      {/* 02 — categories, bento */}
      <section className="store-section">
        <div className="store-container">
          <div className="s-chapter s-reveal">
            <span className="s-chapter__num">٠١</span>
            <span className="s-chapter__line" />
            <SectionLink href="/store/catalog">كل المنتجات</SectionLink>
          </div>

          <div className="s-reveal" style={{ marginBottom: 'var(--sp-8)' }}>
            <h2 className="s-display">ابدأ من اللي بتحبه</h2>
          </div>

          <div className="s-bento s-reveal">
            {categories.map((category, index) => (
              <a
                key={category.id}
                className={`s-bento__item ${index === 0 ? 's-bento__item--big' : ''}`}
                href={`/store/catalog?category=${category.id}`}
                onClick={(event) => { event.preventDefault(); go(`/store/catalog?category=${category.id}`); }}
              >
                {category.image_path && <img src={imageUrl(category.image_path) ?? ''} alt="" loading="lazy" />}
                <span className="s-bento__body">
                  <span className="s-bento__name">{category.name}</span>
                  <span className="s-bento__meta">{arNum(category.products_count, 0)} منتج</span>
                </span>
              </a>
            ))}
          </div>
        </div>
      </section>

      {/* full-bleed band */}
      <section className="s-band s-bleed">
        <img src="/demo/hero-box.jpg" alt="" loading="lazy" />
        <p className="s-band__quote s-reveal">
          «الكاكاو بيتحمّص على دفعات صغيرة، وكل لوح بيتقطّع <em>قبل ما يوصلك</em> بيوم.»
        </p>
      </section>

      {/* 03 — best sellers, asymmetric */}
      <section className="store-section">
        <div className="store-container">
          <div className="s-chapter s-reveal">
            <span className="s-chapter__num">٠٢</span>
            <span className="s-chapter__line" />
            <SectionLink href="/store/catalog">شوف الكل</SectionLink>
          </div>

          <div className="s-reveal" style={{ marginBottom: 'var(--sp-8)' }}>
            <h2 className="s-display">اللي الناس بترجع له</h2>
          </div>

          <div className="s-grid--editorial s-reveal">
            {best.map((product) => <ProductCard key={product.id} product={product} />)}
          </div>
        </div>
      </section>

      {/* 04 — the story */}
      <section className="s-story store-section">
        <div className="store-container s-story__grid">
          <div className="s-reveal">
            <span className="store-eyebrow" style={{ color: 'var(--s-gold-soft)' }}>الحكاية</span>
            <h2 className="s-display" style={{ marginBottom: 'var(--sp-4)' }}>من حبة الكاكاو للورق الذهبي</h2>
            <p style={{ fontSize: 'var(--fs-sm)', maxWidth: '48ch', marginBottom: 'var(--sp-4)' }}>
              بنختار دفعات كاكاو قليلة ومنشأ واحد، ونحمّصها على دفعات صغيرة عشان الطعم يفضل واضح مش مدفون في السكر.
              كل لوح بيتقطّع ويتغلّف في نفس اليوم، والعلب بتتجمّع بالطلب عشان ماتقعدش على الرف.
            </p>
            <p style={{ fontSize: 'var(--fs-sm)', maxWidth: '48ch' }}>
              عشان كده الكتالوج بيتغيّر: اللي بيخلص بيخلص فعلاً، واللي بيوصل جديد بيبقى من نفس الدفعة.
            </p>

            <div className="s-stats">
              <div className="s-stat">
                <div className="s-stat__value">٧٠٪</div>
                <div className="s-stat__label">حد أدنى للكاكاو في اللوح الداكن</div>
              </div>
              <div className="s-stat">
                <div className="s-stat__value">{arNum(24, 0)}</div>
                <div className="s-stat__label">قطعة في علبة البرالين المشكل</div>
              </div>
            </div>
          </div>

          <div className="s-story__media s-reveal">
            <img src="/demo/couverture.jpg" alt="" loading="lazy" />
          </div>

        </div>
      </section>

      {/* 05 — new arrivals */}
      <section className="store-section">
        <div className="store-container">
          <div className="s-chapter s-reveal">
            <span className="s-chapter__num">٠٣</span>
            <span className="s-chapter__line" />
          </div>

          <div className="s-reveal" style={{ marginBottom: 'var(--sp-8)' }}>
            <h2 className="s-display">وصل حديثًا</h2>
          </div>

          <div className="s-grid--editorial s-reveal">
            {newest.map((product) => (
              <ProductCard key={product.id} product={product} flag={product.is_out ? 'خلص' : undefined} />
            ))}
          </div>
        </div>
      </section>

      {/* brands marquee */}
      <section className="s-marquee" aria-label="البراندات المتاحة">
        <div className="s-marquee__track">
          {[...brands, ...brands, ...brands, ...brands].map((brand, index) => (
            <span className="s-marquee__item" key={brand + index}>{brand} ·</span>
          ))}
        </div>
      </section>

      {/* carton offers */}
      <section className="store-section">
        <div className="store-container">
          <div className="s-banner s-reveal">
            <div className="s-banner__media">
              <img src="/demo/crates.jpg" alt="" loading="lazy" />
            </div>
            <div className="s-banner__body">
              <span className="store-eyebrow" style={{ color: 'var(--s-gold-soft)' }}>عروض الكراتين والعبوات</span>
              <h2 className="s-banner__title">سعر الجملة يبدأ من الكرتونة</h2>
              <p className="s-banner__text">
                الكرتونة بتوفر عن سعر القطعة، وبتتحدد على حسب الكمية والصنف. الأسعار دي للعرض وبتتأكد على واتساب قبل الشحن.
              </p>
              <ul className="s-banner__list">
                {cartons.map((product) => (
                  <li key={product.id}>
                    <span>{product.name}</span>
                    <b>{formatMoney(product.carton?.price)} / كرتونة</b>
                  </li>
                ))}
              </ul>
              <a className="s-btn s-btn--gold" href="#wholesale" onClick={(event) => { event.preventDefault(); document.getElementById('wholesale')?.scrollIntoView({ behavior: 'smooth' }); }}>
                اطلب سعر جملة <IconArrow size={16} />
              </a>
            </div>
          </div>
        </div>
      </section>

      {/* trader CTA */}
      <section className="store-section" id="wholesale" style={{ paddingTop: 0 }}>
        <div className="store-container">
          <div className="s-cta s-reveal">
            <div>
              <span className="store-eyebrow">للتجار وأصحاب المحلات</span>
              <h2 className="s-cta__title">حسابك التجاري يبدأ من هنا</h2>
              <p className="s-cta__text">
                أسعار جملة على كل الأصناف، وحد ائتمان متفق عليه، وكشف حساب شهري. الأوردر بيتأكد من المخزن قبل الشحن.
              </p>
            </div>
            <div style={{ display: 'grid', gap: 'var(--sp-5)' }}>
              <ul className="s-cta__points">
                <li><IconCheck size={16} /> أسعار جملة وعروض كراتين</li>
                <li><IconCheck size={16} /> فاتورة ضريبية من نظام الحسابات</li>
                <li><IconCheck size={16} /> توصيل على المحل أو المخزن</li>
              </ul>
              {contact.whatsapp ? (
                <a className="s-btn s-btn--primary s-btn--lg" href={`https://wa.me/${contact.whatsapp.replace(/\D/g, '')}`} style={{ justifySelf: 'start' }}>
                  اطلب حساب تاجر
                </a>
              ) : (
                <span className="s-note">طلب حساب التاجر بيتفتح مع رقم الواتساب — قريب.</span>
              )}
            </div>
          </div>
        </div>
      </section>

      <Footer />
      <MobileTabBar />
    </>
  );
}
