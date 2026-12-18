import { useEffect, useState } from 'react';
import { imageUrl } from './api';
import { useCart } from './cart';
import type { Product } from './types';
import { arMoney, arNum } from '../format';
import { IconArrow, IconBag, IconCheck, IconClose, IconGift, IconGrid, IconHome, IconMinus, IconPlus, IconReceipt, IconSearch, IconTruck, IconUser } from './icons';

export function go(path: string) {
  window.history.pushState({}, '', path);
  window.dispatchEvent(new PopStateEvent('popstate'));
  window.scrollTo({ top: 0, behavior: 'instant' as ScrollBehavior });
}

export const formatMoney = arMoney;

const NAV = [
  { label: 'الرئيسية', href: '/store' },
  { label: 'الكتالوج', href: '/store/catalog' },
  { label: 'الهدايا', href: '/store/catalog?q=%D9%87%D8%AF%D8%A7%D9%8A%D8%A7' },
  { label: 'الجملة', href: '/store#wholesale' },
];

export function Header({ query }: { query?: string }) {
  const { count, setOpen } = useCart();
  const [term, setTerm] = useState(query ?? '');
  const [scrolled, setScrolled] = useState(false);
  const path = window.location.pathname;

  useEffect(() => {
    const onScroll = () => setScrolled(window.scrollY > 80);
    onScroll();
    window.addEventListener('scroll', onScroll, { passive: true });
    return () => window.removeEventListener('scroll', onScroll);
  }, []);

  return (
    <header className={`s-header ${scrolled ? 's-header--scrolled' : ''}`}>
      <div className="store-container s-header__inner">
        <a href="/store" className="s-logo" onClick={(event) => { event.preventDefault(); go('/store'); }}>
          NEXORA<span className="s-logo__dot">.</span>
          <span className="s-logo__sub">شوكولاتة</span>
        </a>

        <nav className="s-nav" aria-label="أقسام الموقع">
          {NAV.map((item) => (
            <a
              key={item.href}
              href={item.href}
              aria-current={path === item.href && !item.href.includes('#') ? 'page' : undefined}
              onClick={(event) => { event.preventDefault(); go(item.href); }}
            >
              {item.label}
            </a>
          ))}
        </nav>

        <form
          className="s-search"
          role="search"
          onSubmit={(event) => {
            event.preventDefault();
            go(term.trim() ? `/store/catalog?q=${encodeURIComponent(term.trim())}` : '/store/catalog');
          }}
        >
          <span className="s-search__icon"><IconSearch size={18} /></span>
          <input
            type="search"
            value={term}
            onChange={(event) => setTerm(event.target.value)}
            placeholder="دوّر بالاسم أو كود الصنف أو الباركود"
            aria-label="بحث في المنتجات"
          />
        </form>

        <div className="s-actions">
          <button className="s-icon-btn s-search-toggle" aria-label="بحث" onClick={() => go('/store/catalog')} type="button">
            <IconSearch />
          </button>
          <a className="s-icon-btn" href="/store/account" aria-label="حسابي" onClick={(event) => { event.preventDefault(); go('/store/account'); }}>
            <IconUser />
          </a>
          <button className="s-icon-btn" aria-label={`السلة، ${count} صنف`} onClick={() => setOpen(true)} type="button">
            <IconBag />
            {count > 0 && <span className="s-count">{count}</span>}
          </button>
        </div>
      </div>
    </header>
  );
}

export function MobileTabBar() {
  const { count, setOpen } = useCart();
  const path = window.location.pathname;

  return (
    <nav className="s-tabbar" aria-label="تنقل سريع">
      <a className="s-tab" href="/store" aria-current={path === '/store' ? 'page' : undefined} onClick={(event) => { event.preventDefault(); go('/store'); }}>
        <IconHome size={22} />
        الرئيسية
      </a>
      <a className="s-tab" href="/store/catalog" aria-current={path.startsWith('/store/catalog') ? 'page' : undefined} onClick={(event) => { event.preventDefault(); go('/store/catalog'); }}>
        <IconGrid size={22} />
        الأقسام
      </a>
      <a className="s-tab" href="/store/catalog" onClick={(event) => { event.preventDefault(); go('/store/catalog'); }}>
        <IconSearch size={22} />
        البحث
      </a>
      <a className="s-tab" href="/store/orders" aria-current={path.startsWith('/store/orders') ? 'page' : undefined} onClick={(event) => { event.preventDefault(); go('/store/orders'); }}>
        <IconReceipt size={22} />
        طلباتي
      </a>
      <a className="s-tab" href="/store/account" aria-current={path.startsWith('/store/account') ? 'page' : undefined} onClick={(event) => { event.preventDefault(); go('/store/account'); }}>
        <IconUser size={22} />
        حسابي
        {count > 0 && <span className="s-tab__badge">{arNum(count, 0)}</span>}
      </a>
    </nav>
  );
}

type StoreContact = { phone: string | null; whatsapp: string | null; hours: string | null };

/**
 * Contact details come from the server and have no fallback: if a number is not
 * configured the line is not rendered. A placeholder phone in a footer is a number a
 * customer might actually call.
 */
export function useStoreContact(): StoreContact {
  const [contact, setContact] = useState<StoreContact>({ phone: null, whatsapp: null, hours: null });

  useEffect(() => {
    let live = true;
    fetch('/api/store/settings', { headers: { Accept: 'application/json' } })
      .then((response) => (response.ok ? response.json() : null))
      .then((body) => {
        if (live && body?.store) setContact(body.store as StoreContact);
      })
      .catch(() => undefined);
    return () => { live = false; };
  }, []);

  return contact;
}

export function Footer() {
  const contact = useStoreContact();

  return (
    <footer className="s-footer">
      <div className="store-container">
        <div className="s-footer__grid">
          <div className="s-footer__brand">
            <span className="s-logo">NEXORA<span className="s-logo__dot">.</span></span>
            <p>شوكولاتة تُصنع بكميات صغيرة، وبنشحن لكل محافظات مصر.</p>
          </div>

          {contact.phone || contact.whatsapp || contact.hours ? (
            <div>
              <h3>تواصل</h3>
              <ul>
                {contact.phone ? <li><a href={`tel:${contact.phone}`} dir="ltr">{contact.phone}</a></li> : null}
                {contact.whatsapp ? (
                  <li><a href={`https://wa.me/${contact.whatsapp.replace(/\D/g, '')}`}>واتساب الطلبات</a></li>
                ) : null}
                {contact.hours ? <li>{contact.hours}</li> : null}
              </ul>
            </div>
          ) : null}

          <div>
            <h3>سياسات البيع</h3>
            <ul>
              {[
                ['shipping', 'الشحن والتوصيل'],
                ['returns', 'الاستبدال والاسترجاع'],
                ['wholesale', 'شروط حساب التجار'],
                ['pricing', 'الأسعار والدفع'],
              ].map(([key, label]) => (
                <li key={key}>
                  <a
                    href={`/store/policies/${key}`}
                    onClick={(event) => { event.preventDefault(); go(`/store/policies/${key}`); }}
                  >
                    {label}
                  </a>
                </li>
              ))}
            </ul>
          </div>
        </div>

        <div className="s-footer__bottom">
          <span>© ٢٠٢٦ NEXORA — كل الحقوق محفوظة.</span>
          <span>الأسعار بالجنيه المصري وتشمل ضريبة القيمة المضافة.</span>
          <span>نسخة عرض: الأسماء والأسعار والصور تجريبية.</span>
        </div>
      </div>
    </footer>
  );
}

export function ProductCard({ product, flag, wide }: { product: Product; flag?: string; wide?: boolean }) {
  const { add } = useCart();
  const image = imageUrl(product.image_path);
  const unit = product.sale_mode === 'weight' ? 'كيلو' : 'قطعة';

  return (
    <article className={`s-card${wide ? ' s-card--wide' : ''}`}>
      <a
        className="s-card__media"
        href={`/store/product/${product.id}`}
        onClick={(event) => { event.preventDefault(); go(`/store/product/${product.id}`); }}
        aria-label={product.name}
      >
        {image && <img src={image} alt={product.name} loading="lazy" />}
        {flag && <span className={`s-card__flag ${product.is_out ? '' : 's-card__flag--gold'}`}>{flag}</span>}
      </a>

      <div className="s-card__body">
        {product.brand && <span className="s-card__brand">{product.brand}</span>}
        <h3 className="s-card__name">
          <a href={`/store/product/${product.id}`} onClick={(event) => { event.preventDefault(); go(`/store/product/${product.id}`); }}>
            {product.name}
          </a>
        </h3>
        <span className="s-card__meta">{product.package_label}</span>
        {wide && product.description && <p className="s-card__desc">{product.description}</p>}

        <div className="s-card__foot">
          <span className="s-price">
            {product.is_out ? 'خلص' : formatMoney(product.retail_price)}
            {!product.is_out && <small> / {unit}</small>}
          </span>
          <button
            className="s-card__add"
            type="button"
            disabled={product.is_out}
            aria-label={product.is_out ? 'خلص من المخزن' : `أضف ${product.name} للسلة`}
            onClick={() =>
              add({
                product_id: product.id,
                name: product.name,
                image: product.image_path,
                unit: product.sale_mode === 'weight' ? 'kilo' : 'piece',
                unit_label: unit,
                quantity: 1,
                price: product.retail_price ?? 0,
              })
            }
          >
            <IconPlus />
          </button>
        </div>
      </div>
    </article>
  );
}

export function CartDrawer() {
  const { lines, open, setOpen, setQuantity, remove, total } = useCart();

  if (!open) return null;

  return (
    <div className="s-drawer" role="dialog" aria-modal="true" aria-label="سلة المشتريات">
      <button className="s-drawer__scrim" onClick={() => setOpen(false)} aria-label="إغلاق" type="button" />
      <div className="s-drawer__panel">
        <div className="s-drawer__head">
          <h2>السلة</h2>
          <button className="s-icon-btn" onClick={() => setOpen(false)} aria-label="إغلاق" type="button">
            <IconClose />
          </button>
        </div>

        <div className="s-drawer__body">
          {lines.length === 0 && <p className="s-note">السلة فاضية — اختار حاجة من الكتالوج.</p>}

          {lines.map((line) => (
            <div className="s-line" key={line.key}>
              {line.image ? <img src={imageUrl(line.image) ?? ''} alt="" /> : <div />}
              <div>
                <div className="s-line__name">{line.name}</div>
                <div className="s-line__meta">{line.unit_label} · {formatMoney(line.price)}</div>
                <div className="s-stepper" style={{ marginTop: 'var(--sp-2)' }}>
                  <button type="button" onClick={() => setQuantity(line.key, line.quantity - 1)} aria-label="تقليل">
                    <IconMinus size={16} />
                  </button>
                  <span>{arNum(line.quantity, 0)}</span>
                  <button type="button" onClick={() => setQuantity(line.key, line.quantity + 1)} aria-label="زيادة">
                    <IconPlus size={16} />
                  </button>
                </div>
              </div>
              <div style={{ display: 'grid', gap: 'var(--sp-2)', justifyItems: 'end' }}>
                <span className="s-line__price">{formatMoney(line.price * line.quantity)}</span>
                <button type="button" className="s-link" style={{ background: 'none', border: 0, color: 'var(--s-ink-muted)', fontSize: 'var(--fs-xs)' }} onClick={() => remove(line.key)}>
                  حذف
                </button>
              </div>
            </div>
          ))}
        </div>

        {lines.length > 0 && (
          <div className="s-drawer__foot">
            <div className="s-total-row s-total-row--strong">
              <span>الإجمالي</span>
              <span>{formatMoney(total)}</span>
            </div>
            <button
              className="s-btn s-btn--gold s-btn--block"
              type="button"
              onClick={() => { setOpen(false); go('/store/cart'); }}
            >
              السلة والدفع
            </button>
          </div>
        )}
      </div>
    </div>
  );
}

export function TrustRow() {
  return (
    <ul className="s-hero__trust">
      <li><IconTruck size={16} /> توصيل نفس اليوم داخل القاهرة</li>
      <li><IconGift size={16} /> تغليف هدايا وكارت إهداء</li>
      <li><IconCheck size={16} /> مخزون محدّث يوميًا</li>
    </ul>
  );
}

export function SectionLink({ href, children }: { href: string; children: React.ReactNode }) {
  return (
    <a className="store-link" href={href} onClick={(event) => { event.preventDefault(); go(href); }}>
      {children} <IconArrow size={14} />
    </a>
  );
}
