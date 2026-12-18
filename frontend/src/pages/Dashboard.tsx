import { useEffect, useState } from 'react';
import { api } from '../api';
import { money, num } from '../format';

type Summary = Awaited<ReturnType<typeof api.dashboard>>;

export default function Dashboard({ onGoStock }: { onGoStock: () => void }) {
  const [summary, setSummary] = useState<Summary | null>(null);

  useEffect(() => {
    api.dashboard().then(setSummary).catch(() => undefined);
  }, []);

  return (
    <>
      <div className="page-head">
        <div>
          <h1 className="page-title">لوحة التحكم</h1>
          <p className="page-sub">المخزون والأوردرات من نفس المصدر: جدول المخزون.</p>
        </div>
      </div>

      <div className="stats">
        <div className="stat">
          <div className="stat-label">أصناف شغالة</div>
          <div className="stat-value">{summary ? num(summary.products) : '—'}</div>
        </div>
        <div className="stat">
          <div className="stat-label">خلص من المخزون</div>
          <div className="stat-value" style={{ color: 'var(--danger)' }}>{summary ? num(summary.stock.out_of_stock) : '—'}</div>
          <div className="stat-hint">مش هيتطلب أونلاين</div>
        </div>
        <div className="stat">
          <div className="stat-label">قرب يخلص</div>
          <div className="stat-value" style={{ color: 'var(--warn)' }}>{summary ? num(summary.stock.low) : '—'}</div>
          <div className="stat-hint">تحت حد التنبيه</div>
        </div>
        <div className="stat">
          <div className="stat-label">أوردرات النهاردة</div>
          <div className="stat-value">{summary ? num(summary.orders.today) : '—'}</div>
          <div className="stat-hint">مبيعات: {money(summary?.orders.revenue_today ?? 0)}</div>
        </div>
      </div>

      <div className="card form-card">
        <h2 className="card-title" style={{ marginBottom: 8 }}>ابدأ من المخزون</h2>
        <p className="muted" style={{ marginTop: 0 }}>
          المخزون بيبدأ فاضي. أدخل الكميات الحقيقية من شاشة المخزون أو من ملف Excel، وبعد كده كل بيع بيخصم من نفس الرقم.
        </p>
        <button className="btn btn-primary" onClick={onGoStock}>افتح شاشة المخزون</button>
      </div>
    </>
  );
}
