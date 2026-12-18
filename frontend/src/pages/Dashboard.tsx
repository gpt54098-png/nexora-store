import { useEffect, useState } from 'react';
import { api } from '../api';
import { money, num, STATUS_LABELS } from '../format';

type Summary = Awaited<ReturnType<typeof api.dashboard>>;

const UNIT_LABELS: Record<string, string> = { gram: 'جم', piece: 'قطعة' };

function unit(quantity: number, baseUnit: string) {
  if (baseUnit === 'gram' && quantity >= 1000) {
    return `${num(quantity / 1000)} كيلو`;
  }
  return `${num(quantity)} ${UNIT_LABELS[baseUnit] ?? baseUnit}`;
}

function timeOf(iso: string | null) {
  if (!iso) return '—';
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '—';
  return date.toLocaleTimeString('ar-EG', { hour: '2-digit', minute: '2-digit' });
}

export default function Dashboard({ onGoStock, onGoOrders }: { onGoStock: () => void; onGoOrders: () => void }) {
  const [summary, setSummary] = useState<Summary | null>(null);

  useEffect(() => {
    api.dashboard().then(setSummary).catch(() => undefined);
  }, []);

  const recent = summary?.recent_orders ?? [];
  const low = summary?.low_stock ?? [];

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
          <div className="stat-hint">وصل لحد التنبيه بتاعه</div>
        </div>
        <div className="stat">
          <div className="stat-label">أوردرات النهاردة</div>
          <div className="stat-value">{summary ? num(summary.orders.today) : '—'}</div>
          <div className="stat-hint">مبيعات: {money(summary?.orders.revenue_today ?? 0)}</div>
        </div>
      </div>

      <div style={{ display: 'grid', gap: 16, gridTemplateColumns: 'repeat(auto-fit, minmax(320px, 1fr))', marginBottom: 16 }}>
        <div className="card">
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
            <h2 className="card-title" style={{ margin: 0 }}>آخر الأوردرات</h2>
            <button className="btn" onClick={onGoOrders}>كل الأوردرات</button>
          </div>
          {recent.length === 0 ? (
            <p className="muted" style={{ marginBottom: 0 }}>مفيش أوردرات لسه. أول أوردر هيظهر هنا فورًا.</p>
          ) : (
            <div className="table-wrap" style={{ marginTop: 12 }}>
              <table>
                <thead>
                  <tr>
                    <th>الأوردر</th>
                    <th>العميل</th>
                    <th>الحالة</th>
                    <th>الإجمالي</th>
                  </tr>
                </thead>
                <tbody>
                  {recent.map((order) => (
                    <tr key={order.id}>
                      <td>
                        <div>{order.number}</div>
                        <div className="muted" style={{ fontSize: 12 }}>{timeOf(order.created_at)}</div>
                      </td>
                      <td>{order.customer_name}</td>
                      <td>{STATUS_LABELS[order.status] ?? order.status}</td>
                      <td>{money(order.total)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </div>

        <div className="card">
          <div style={{ display: 'flex', alignItems: 'center', justifyContent: 'space-between', gap: 12 }}>
            <h2 className="card-title" style={{ margin: 0 }}>مخزون قرب يخلص</h2>
            <button className="btn" onClick={onGoStock}>افتح المخزون</button>
          </div>
          {low.length === 0 ? (
            <p className="muted" style={{ marginBottom: 0 }}>مفيش صنف وصل لحد التنبيه بتاعه.</p>
          ) : (
            <div className="table-wrap" style={{ marginTop: 12 }}>
              <table>
                <thead>
                  <tr>
                    <th>الصنف</th>
                    <th>المتاح</th>
                    <th>حد التنبيه</th>
                  </tr>
                </thead>
                <tbody>
                  {low.map((row) => (
                    <tr key={row.id}>
                      <td>{row.name}</td>
                      <td style={{ color: row.out ? 'var(--danger)' : 'var(--warn)' }}>
                        {row.out ? 'خلص' : unit(row.quantity, row.base_unit)}
                      </td>
                      <td>{row.threshold > 0 ? unit(row.threshold, row.base_unit) : '—'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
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
