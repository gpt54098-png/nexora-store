import { useEffect, useMemo, useState } from 'react';
import { storeApi } from './api';
import type { Category, Product } from './types';
import { Footer, go, Header, MobileTabBar, ProductCard } from './parts';
import { IconSearch } from './icons';
import { arNum } from '../format';

type Sort = 'featured' | 'price-asc' | 'price-desc';

export default function Catalog() {
  const params = new URLSearchParams(window.location.search);
  const initialQuery = params.get('q') ?? '';
  const initialCategory = Number(params.get('category') ?? 0) || 0;
  const initialBrand = params.get('brand') ?? '';

  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [loading, setLoading] = useState(true);

  const [category, setCategory] = useState(initialCategory);
  const [brand, setBrand] = useState(initialBrand);
  const [availableOnly, setAvailableOnly] = useState(false);
  const [weight, setWeight] = useState(0);
  const [priceBand, setPriceBand] = useState('all');
  const [sort, setSort] = useState<Sort>('featured');
  const [term, setTerm] = useState(initialQuery);
  const [filtersOpen, setFiltersOpen] = useState(false);

  useEffect(() => {
    storeApi.categories().then((result) => setCategories(result.categories)).catch(() => setCategories([]));
  }, []);

  useEffect(() => {
    setLoading(true);
    storeApi
      .products({ q: term || undefined })
      .then((result) => setProducts(result.data))
      .catch(() => setProducts([]))
      .finally(() => setLoading(false));
  }, [term]);

  const brands = useMemo(
    () => Array.from(new Set(products.map((product) => product.brand).filter((value): value is string => Boolean(value)))),
    [products],
  );

  const weights = useMemo(
    () => Array.from(new Set(products.map((product) => product.weight_grams).filter((value): value is number => Boolean(value)))).sort((a, b) => a - b),
    [products],
  );

  const visible = useMemo(() => {
    let list = products.filter((product) => {
      if (category && product.category_id !== category) return false;
      if (brand && product.brand !== brand) return false;
      if (availableOnly && product.is_out) return false;
      if (weight && product.weight_grams !== weight) return false;
      if (priceBand === 'under-200' && (product.retail_price ?? 0) >= 200) return false;
      if (priceBand === '200-500' && ((product.retail_price ?? 0) < 200 || (product.retail_price ?? 0) > 500)) return false;
      if (priceBand === 'over-500' && (product.retail_price ?? 0) <= 500) return false;
      return true;
    });

    if (sort === 'price-asc') list = [...list].sort((a, b) => (a.retail_price ?? 0) - (b.retail_price ?? 0));
    if (sort === 'price-desc') list = [...list].sort((a, b) => (b.retail_price ?? 0) - (a.retail_price ?? 0));

    return list;
  }, [products, category, brand, availableOnly, sort, weight, priceBand]);

  const activeFilters =
    (category !== 0 ? 1 : 0) +
    (brand ? 1 : 0) +
    (weight ? 1 : 0) +
    (priceBand !== 'all' ? 1 : 0) +
    (availableOnly ? 1 : 0) +
    (sort !== 'featured' ? 1 : 0);

  return (
    <>
      <Header query={initialQuery} />

      <section className="s-mast s-mast--tight">
        <div className="store-container">
          <div className="s-mast__row">
            <span className="s-hero__eyebrow">الكتالوج</span>
            <span className="s-mast__count">
              {loading ? 'بنجهّز المنتجات…' : `${arNum(visible.length, 0)} منتج`}
            </span>
          </div>
          <h1 className="s-mast__title">كل الشوكولاتة</h1>
          <p className="s-mast__sub">
            ألواح داكنة، برالين، وعلب هدايا — توصيل نفس اليوم داخل القاهرة، و٤٨ ساعة لباقي المحافظات.
          </p>
        </div>
      </section>

      <div className="store-container">
        <nav className="s-breadcrumb" aria-label="مسار">
          <a href="/store" onClick={(event) => { event.preventDefault(); go('/store'); }}>الرئيسية</a>
          <span>/</span>
          <span>الكتالوج</span>
        </nav>

        <button
          className="s-filters__toggle"
          type="button"
          aria-expanded={filtersOpen}
          onClick={() => setFiltersOpen((value) => !value)}
        >
          <span>فلاتر{activeFilters > 0 ? ` · ${arNum(activeFilters, 0)}` : ''}</span>
          <span aria-hidden="true">⌄</span>
        </button>

        <div className={'s-filters s-filters--rail' + (filtersOpen ? ' is-open' : '')}>
          <form
            role="search"
            onSubmit={(event) => event.preventDefault()}
            style={{ display: 'flex', gap: 'var(--sp-2)' }}
          >
            <div className="s-search" style={{ display: 'block', flex: 1, maxWidth: 560 }}>
              <span className="s-search__icon" aria-hidden="true"><IconSearch size={18} /></span>
              <input
                type="search"
                value={term}
                onChange={(event) => setTerm(event.target.value)}
                placeholder="اسم المنتج، كود الصنف، أو الباركود"
                aria-label="بحث"
              />
            </div>
          </form>

          <div className="s-filter-row" role="group" aria-label="التصنيف">
            <button className="s-pill" type="button" aria-pressed={category === 0} onClick={() => setCategory(0)}>
              الكل
            </button>
            {categories.map((item) => (
              <button
                key={item.id}
                className="s-pill"
                type="button"
                aria-pressed={category === item.id}
                onClick={() => setCategory(item.id)}
              >
                {item.name}
              </button>
            ))}
          </div>

          <div className="s-filter-row" style={{ flexWrap: 'wrap', alignItems: 'center' }}>
            <select className="s-select" value={brand} onChange={(event) => setBrand(event.target.value)} aria-label="البراند">
              <option value="">كل البراندات</option>
              {brands.map((item) => (
                <option key={item} value={item}>{item}</option>
              ))}
            </select>

            <select className="s-select" value={sort} onChange={(event) => setSort(event.target.value as Sort)} aria-label="الترتيب">
              <option value="featured">الترتيب: المميز أولًا</option>
              <option value="price-asc">السعر: من الأقل</option>
              <option value="price-desc">السعر: من الأعلى</option>
            </select>

            <select className="s-select" value={weight} onChange={(event) => setWeight(Number(event.target.value))} aria-label="الوزن">
              <option value={0}>كل الأوزان</option>
              {weights.map((value) => (
                <option key={value} value={value}>{value >= 1000 ? `${value / 1000} كجم` : `${value} جم`}</option>
              ))}
            </select>

            <select className="s-select" value={priceBand} onChange={(event) => setPriceBand(event.target.value)} aria-label="السعر">
              <option value="all">كل الأسعار</option>
              <option value="under-200">أقل من ٢٠٠ ج.م</option>
              <option value="200-500">٢٠٠ – ٥٠٠ ج.م</option>
              <option value="over-500">أكثر من ٥٠٠ ج.م</option>
            </select>

            <button className="s-pill" type="button" aria-pressed={availableOnly} onClick={() => setAvailableOnly((value) => !value)}>
              المتاح حاليًا
            </button>
          </div>
        </div>

        {!loading && visible.length === 0 && (
          <div className="s-empty">
            <p>مفيش منتجات مطابقة للفلاتر دي.</p>
            <button
              className="s-btn s-btn--ghost"
              style={{ marginTop: 'var(--sp-4)' }}
              type="button"
              onClick={() => { setCategory(0); setBrand(''); setAvailableOnly(false); setTerm(''); setWeight(0); setPriceBand('all'); }}
            >
              شيل الفلاتر
            </button>
          </div>
        )}

        <div className="s-index">
          {visible.map((product, index) => (
            <ProductCard key={product.id} product={product} flag={product.is_out ? 'خلص' : undefined} wide={index % 7 === 0} />
          ))}
        </div>
      </div>

      <Footer />
      <MobileTabBar />
    </>
  );
}
