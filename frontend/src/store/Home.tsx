import { useEffect, useState } from 'react';
import { storeApi, imageUrl } from './api';
import type { Category, Product } from './types';
import { Footer, formatMoney, go, Header, MobileTabBar, ProductCard, SectionLink, TrustRow } from './parts';
import { arNum } from '../format';
import { IconArrow, IconCheck } from './icons';

export default function Home() {
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);

  useEffect(() => {
    storeApi.products().then((result) => setProducts(result.data)).catch(() => setProducts([]));
    storeApi.categories().then((result) => setCategories(result.categories)).catch(() => setCategories([]));
  }, []);

  const best = products.slice(0, 4);
  const newest = products.slice(4, 8);
  const cartons = products.filter((product) => product.carton?.price).slice(0, 3);
  const brands = Array.from(new Set(products.map((product) => product.brand).filter((brand): brand is string => Boolean(brand))));

  return (
    <>
      <Header />

      <section className="s-hero">
        <img className="s-hero__media" src="/demo/hero-dark.jpg" alt="" />
        <div className="store-container">
          <div className="s-hero__content">
          <span className="s-hero__eyebrow">تحميص صغير · كاكاو مختار</span>
          <h1 className="s-hero__title">شوكولاتة تُصنع لتُتذكّر</h1>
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
          </div>
        </div>
      </section>

      <section className="store-section">
        <div className="store-container">
          <div className="store-section-head">
            <div>
              <span className="store-eyebrow">الأقسام</span>
              <h2>ابدأ من اللي بتحبه</h2>
            </div>
            <SectionLink href="/store/catalog">كل المنتجات</SectionLink>
          </div>

          <div className="s-cats">
            {categories.map((category) => (
              <a
                key={category.id}
                className="s-cat"
                href={`/store/catalog?category=${category.id}`}
                onClick={(event) => { event.preventDefault(); go(`/store/catalog?category=${category.id}`); }}
              >
                {category.image_path && <img src={imageUrl(category.image_path) ?? ''} alt="" loading="lazy" />}
                <span className="s-cat__body">
                  <span className="s-cat__name">{category.name}</span>
                  <span className="s-cat__count">{arNum(category.products_count, 0)} منتج</span>
                </span>
              </a>
            ))}
          </div>
        </div>
      </section>

      <section className="store-section store-section--tight">
        <div className="store-container">
          <div className="store-section-head">
            <div>
              <span className="store-eyebrow">الأكثر مبيعًا</span>
              <h2>اللي الناس بترجع له</h2>
            </div>
            <SectionLink href="/store/catalog">شوف الكل</SectionLink>
          </div>
          <div className="s-grid">
            {best.map((product) => <ProductCard key={product.id} product={product} />)}
          </div>
        </div>
      </section>

      <section className="store-section store-section--tight">
        <div className="store-container">
          <div className="store-section-head">
            <div>
              <span className="store-eyebrow">وصل حديثًا</span>
              <h2>أحدث المنتجات والعروض</h2>
            </div>
          </div>
          <div className="s-grid">
            {newest.map((product) => (
              <ProductCard key={product.id} product={product} flag={product.is_out ? 'خلص' : undefined} />
            ))}
          </div>
        </div>
      </section>

      <section className="store-section store-section--tight">
        <div className="store-container">
          <div className="s-banner">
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

      <section className="store-section store-section--tight">
        <div className="store-container">
          <div className="store-section-head">
            <div>
              <span className="store-eyebrow">البراندات المتاحة</span>
              <h2>بيوت شوكولاتة بنشتغل معاها</h2>
            </div>
          </div>
          <div className="s-brands">
            {brands.map((brand) => (
              <a key={brand} className="s-brand" href={`/store/catalog?brand=${encodeURIComponent(brand)}`} onClick={(event) => { event.preventDefault(); go(`/store/catalog?brand=${encodeURIComponent(brand)}`); }}>
                {brand}
              </a>
            ))}
          </div>
        </div>
      </section>

      <section className="store-section" id="wholesale">
        <div className="store-container">
          <div className="s-cta">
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
              <a className="s-btn s-btn--primary s-btn--lg" href="https://wa.me/201000000000" style={{ justifySelf: 'start' }}>
                اطلب حساب تاجر
              </a>
            </div>
          </div>
        </div>
      </section>

      <Footer />
      <MobileTabBar />
    </>
  );
}
