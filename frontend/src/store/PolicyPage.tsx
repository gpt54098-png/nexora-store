import { useEffect, useState } from 'react';
import { storeApi } from './api';
import { Footer, formatMoney, go, Header, MobileTabBar } from './parts';
import type { DeliveryZone } from './types';

type PolicyKey = 'shipping' | 'returns' | 'wholesale' | 'pricing';

/**
 * The four policy pages.
 *
 * Anything that is Bilal's decision, not ours, carries a visible «قرار مطلوب» marker so he
 * can answer them in one pass. They are markers for review, not customer copy: a page with
 * open items says so at the top.
 */
const PAGES: Record<PolicyKey, { title: string; eyebrow: string; intro: string }> = {
  shipping: {
    eyebrow: 'سياسات البيع',
    title: 'الشحن والتوصيل',
    intro: 'الشحن بيتحسب على المنطقة، وبيظهر على الأوردر قبل التأكيد — مش بعده.',
  },
  returns: {
    eyebrow: 'سياسات البيع',
    title: 'الاستبدال والاسترجاع',
    intro: 'بنقبل الاسترجاع في الحدود اللي تحت، وبنقولها من الأول بدل ما تحتاج تسأل.',
  },
  wholesale: {
    eyebrow: 'سياسات البيع',
    title: 'شروط حساب التجار',
    intro: 'حساب التاجر بيتفتح باتفاق مكتوب. الصفحة دي هيكل، والشروط التجارية بتتكتب لما تتحدد.',
  },
  pricing: {
    eyebrow: 'سياسات البيع',
    title: 'الأسعار والدفع',
    intro: 'الأسعار بالجنيه المصري، والدفع عند الاستلام.',
  },
};

function Todo({ children }: { children: React.ReactNode }) {
  return (
    <span className="s-todo" title="بند محتاج قرار صاحب المتجر">
      <span className="s-todo__tag">قرار مطلوب</span>
      {children}
    </span>
  );
}

export default function PolicyPage({ page }: { page: PolicyKey }) {
  const meta = PAGES[page] ?? PAGES.shipping;
  const [zones, setZones] = useState<DeliveryZone[]>([]);

  useEffect(() => {
    if (page !== 'shipping') return;
    storeApi.deliveryZones().then((result) => setZones(result.zones)).catch(() => setZones([]));
  }, [page]);

  const hasTodo = page === 'returns' || page === 'wholesale';

  return (
    <>
      <Header />

      <section className="s-mast s-mast--tight">
        <div className="store-container">
          <span className="s-hero__eyebrow">{meta.eyebrow}</span>
          <h1 className="s-mast__title">{meta.title}</h1>
          <p className="s-mast__sub">{meta.intro}</p>
        </div>
      </section>

      <div className="store-container">
        <article className="s-policy">
          {hasTodo ? (
            <p className="s-policy__banner">
              الصفحة دي فيها بنود لسه محتاجة قرار صاحب المتجر (معلّمة بـ«قرار مطلوب»)،
              ومش بتتعرض للعميل قبل ما تتحدد.
            </p>
          ) : null}

          {page === 'shipping' ? (
            <>
              <h2>المناطق والشحن</h2>
              <div className="s-policy__table">
                <div className="s-policy__row s-policy__row--head">
                  <span>المنطقة</span>
                  <span>الشحن</span>
                  <span>مجاني فوق</span>
                  <span>الحد الأدنى</span>
                  <span>التوصيل</span>
                </div>
                {zones.map((zone) => (
                  <div className="s-policy__row" key={zone.id}>
                    <span className="s-policy__name">{zone.name}</span>
                    <span data-label="الشحن">{formatMoney(zone.fee)}</span>
                    <span data-label="مجاني فوق">{zone.free_over !== null ? formatMoney(zone.free_over) : '—'}</span>
                    <span data-label="الحد الأدنى">{formatMoney(zone.min_order)}</span>
                    <span data-label="التوصيل">{zone.delivery_time ?? 'بيتأكد قبل الشحن'}</span>
                  </div>
                ))}
              </div>
              <p className="s-note">
                الجدول ده هو نفسه اللي بيتحسب على الأوردر في صفحة الدفع — مصدر واحد، مفيش رقمين.
              </p>

              <h2>إمتى بنشحن</h2>
              <ul>
                <li>الأوردر بيتجهّز بعد تأكيده، والتأكيد بيتم قبل الشحن.</li>
                <li>مواعيد التوصيل في الجدول فوق، وبتتأكد على الأوردر نفسه قبل ما يخرج.</li>
                <li>لو حاجة خلصت بعد الأوردر، بنبلّغك قبل الشحن ومفيش أي مبلغ بيتخصم.</li>
              </ul>

              <h2>لو مفيش حد استلم</h2>
              <p>
                المندوب بيحاول التوصيل، ولو مفيش حد بنتفق على ميعاد تاني.
                <Todo>هل في رسوم لإعادة المحاولة؟</Todo>
              </p>
            </>
          ) : null}

          {page === 'returns' ? (
            <>
              <h2>مدة الاسترجاع</h2>
              <p>
                تقدر ترجّع أو تستبدل خلال <strong>١٤ يومًا</strong> من الاستلام، بشرط إن المنتج
                بحالته الأصلية ومتفتحش.
                <Todo>المدة النهائية (١٤ يوم هي المقترح) وبدايتها من الشحن ولا من الاستلام؟</Todo>
              </p>

              <h2>اللي مينفعش يترجع</h2>
              <p>
                أي منتج اتفتح أو اتكسر ختمه مينفعش يترجع — الشوكولاتة سريعة التأثر بالحرارة
                والرطوبة، ومش بنقدر نضمن سلامتها بعد ما تتفتح. البنود دي مش قابلة للتفاوض لأنها
                مسألة سلامة غذائية، مش سياسة تسويق.
              </p>

              <h2>لو وصل تالف أو غلط</h2>
              <p>
                صوّر المنتج والتغليف وقت الاستلام وكلّمنا في نفس اليوم، وبنستبدله أو بنرجّع قيمته.
                <Todo>مين بيستحمل مصاريف الإرجاع في الحالة دي، وإيه أقصى مدة للإبلاغ؟</Todo>
              </p>

              <h2>مصاريف الإرجاع</h2>
              <p>
                الإرجاع بسبب عيب في المنتج أو خطأ مننا علينا. الإرجاع بسبب تغيير رأي:
                <Todo>مين بيدفع شحن الإرجاع في الحالة دي؟</Todo>
              </p>

              <h2>الاسترداد</h2>
              <p>
                بنرد المبلغ بنفس طريقة التحصيل بعد استلام المنتج ومراجعته.
                <Todo>مدة الاسترداد بالأيام بعد المراجعة.</Todo>
              </p>
            </>
          ) : null}

          {page === 'wholesale' ? (
            <>
              <h2>مين بيفتح حساب تاجر</h2>
              <p>
                محلات وموزعين بيشتروا بكميات. الحساب بيتفتح باتفاق مكتوب، ومابيتفتحش أونلاين
                لوحده.
                <Todo>شروط الأهلية (سجل تجاري؟ بطاقة ضريبية؟ حد أدنى للكمية؟)</Todo>
              </p>

              <h2>الأسعار والخصومات</h2>
              <p>
                أسعار الجملة بتتحدد حسب الصنف والكمية، وبتتسجل على الحساب.
                <Todo>شرائح الكميات ونسب الخصم لكل شريحة.</Todo>
              </p>

              <h2>الائتمان والتحصيل</h2>
              <p>
                حد الائتمان ومدة السداد بيتفق عليهم لكل حساب على حدة، وبيتسجلوا في نظام الحسابات.
                <Todo>حد الائتمان الافتراضي ومدة السداد.</Todo>
              </p>

              <h2>التوصيل والفاتورة</h2>
              <p>
                التوصيل على المحل أو المخزن، والفاتورة الضريبية بتصدر من نظام الحسابات.
                <Todo>شروط التوصيل للتجار (شحن مجاني فوق كام؟ مين بيتحمل النقل؟)</Todo>
              </p>
            </>
          ) : null}

          {page === 'pricing' ? (
            <>
              <h2>العملة والأسعار</h2>
              <p>
                كل الأسعار بالجنيه المصري (ج.م). السعر اللي بتشوفه على صفحة المنتج هو اللي
                بيتحسب على الأوردر — مفيش مفاجآت وقت الدفع.
              </p>

              <h2>الدفع</h2>
              <p>
                الدفع عند الاستلام فقط: بتدفع للمندوب وقت التسليم، نقدًا. مفيش دفع أونلاين
                ومفيش كارت.
              </p>

              <h2>الضريبة</h2>
              <p>
                الفاتورة الضريبية بتصدر من نظام الحسابات بتاع الشركة، مش من المتجر.
                <Todo>هل الأسعار المعروضة شاملة ضريبة القيمة المضافة ولا بتتضاف؟</Todo>
              </p>

              <h2>تغيّر الأسعار</h2>
              <p>
                السعر بيتثبت وقت تأكيد الأوردر. لو السعر اتغير بعد كده، الأوردر المؤكد بيفضل
                بسعره.
              </p>
            </>
          ) : null}

          <div className="s-policy__nav">
            {(Object.keys(PAGES) as PolicyKey[])
              .filter((key) => key !== page)
              .map((key) => (
                <a
                  key={key}
                  href={`/store/policies/${key}`}
                  onClick={(event) => { event.preventDefault(); go(`/store/policies/${key}`); }}
                >
                  {PAGES[key].title}
                </a>
              ))}
          </div>
        </article>
      </div>

      <Footer />
      <MobileTabBar />
    </>
  );
}
