import { useState } from 'react';
import { arMoney, toArabicDigits } from '../format';
import { Footer, Header, MobileTabBar, formatMoney, go, useStoreContact } from './parts';
import { IconCheck } from './icons';
import { readOrders, readProfile, saveProfile } from './profile';

export default function Account() {
  const contact = useStoreContact();
  const [profile, setProfile] = useState(readProfile());
  const [saved, setSaved] = useState(false);
  const orders = readOrders();

  return (
    <>
      <Header />

      <div className="store-container" style={{ paddingBottom: 'var(--sp-16)' }}>
        <nav className="s-breadcrumb" aria-label="مسار">
          <a href="/store" onClick={(event) => { event.preventDefault(); go('/store'); }}>الرئيسية</a>
          <span>/</span>
          <span>حسابي</span>
        </nav>

        <div className="store-section-head" style={{ marginBottom: 'var(--sp-6)' }}>
          <div>
            <span className="store-eyebrow">بياناتي</span>
            <h1 style={{ fontSize: 'var(--fs-h1)' }}>حسابي</h1>
            <p className="s-results-count" style={{ marginTop: 'var(--sp-2)' }}>
              الاسم والموبايل والعنوان بيتحفظوا على الجهاز ده وبيملّوا فورم الطلب تلقائيًا.
            </p>
            <p className="s-note" style={{ marginTop: 'var(--sp-2)' }}>
              البيانات محفوظة على المتصفح ده بس — مش على السيرفر، ومش هتلاقيها من جهاز تاني.
            </p>
          </div>
        </div>

        <form
          className="s-cta"
          style={{ gridTemplateColumns: '1fr', maxWidth: 620 }}
          onSubmit={(event) => {
            event.preventDefault();
            saveProfile(profile);
            setSaved(true);
          }}
        >
          <div className="s-field">
            <label htmlFor="acc-name">الاسم</label>
            <input id="acc-name" value={profile.name} onChange={(event) => setProfile({ ...profile, name: event.target.value })} />
          </div>
          <div className="s-field">
            <label htmlFor="acc-phone">الموبايل</label>
            <input id="acc-phone" value={profile.phone} onChange={(event) => setProfile({ ...profile, phone: event.target.value })} inputMode="tel" />
          </div>
          <div className="s-field">
            <label htmlFor="acc-address">العنوان</label>
            <input id="acc-address" value={profile.address} onChange={(event) => setProfile({ ...profile, address: event.target.value })} />
          </div>
          <button className="s-btn s-btn--primary" type="submit">
            {saved ? 'اتحفظ' : 'حفظ البيانات'}
          </button>
          {saved && <p className="s-note"><IconCheck size={14} /> البيانات محفوظة على الجهاز ده.</p>}
        </form>

        <div style={{ marginTop: 'var(--sp-8)' }}>
          <div className="store-section-head" style={{ marginBottom: 'var(--sp-3)' }}>
            <h2 style={{ fontSize: 'var(--fs-h3)' }}>آخر طلباتي</h2>
            <a className="store-link" href="/store/orders" onClick={(event) => { event.preventDefault(); go('/store/orders'); }}>متابعة طلب</a>
          </div>

          {orders.length === 0 ? (
            <div className="s-empty">لسه مفيش طلبات على الجهاز ده.</div>
          ) : (
            <ul style={{ display: 'grid', gap: 'var(--sp-2)' }}>
              {orders.map((order) => (
                <li key={order.number} className="s-unit">
                  <span className="s-unit__label">{order.number}</span>
                  <span className="s-unit__price">{formatMoney(order.total)}</span>
                </li>
              ))}
            </ul>
          )}
        </div>

        <div className="s-cta" style={{ marginTop: 'var(--sp-8)' }}>
          <div>
            <span className="store-eyebrow">تجار</span>
            <h2 className="s-cta__title" style={{ fontSize: 'var(--fs-h2)' }}>عندك محل؟ اطلب أسعار جملة</h2>
            <p className="s-cta__text">حساب تجاري بأسعار جملة وحد ائتمان وكشف حساب شهري.</p>
          </div>
          {contact.whatsapp ? (
            <a className="s-btn s-btn--primary" href={`https://wa.me/${contact.whatsapp.replace(/\D/g, '')}`} style={{ justifySelf: 'start' }}>اطلب حساب تاجر</a>
          ) : (
            <span className="s-note">رقم الواتساب بيتسجل قريب — تقدر تطلب حساب تاجر من الفرع.</span>
          )}
        </div>

        <p className="s-note" style={{ marginTop: 'var(--sp-6)' }}>
          رقم الأوردر بيبدأ بـ SO-، ومثال: {toArabicDigits('SO-261218-00001')}
        </p>
      </div>

      <Footer />
      <MobileTabBar />
    </>
  );
}
