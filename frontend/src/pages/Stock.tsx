import { useEffect, useMemo, useState } from 'react';
import { api, type Move, type StockRow } from '../api';
import { money, quantity, REASON_LABELS, trim, num } from '../format';

export default function Stock() {
  const [rows, setRows] = useState<StockRow[]>([]);
  const [summary, setSummary] = useState({ products: 0, out: 0, low: 0 });
  const [query, setQuery] = useState('');
  const [lowOnly, setLowOnly] = useState(false);
  const [loading, setLoading] = useState(true);

  const [editing, setEditing] = useState<StockRow | null>(null);
  const [editValue, setEditValue] = useState('');
  const [editReason, setEditReason] = useState('opening');
  const [editNote, setEditNote] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState<string | null>(null);

  const [movesFor, setMovesFor] = useState<StockRow | null>(null);
  const [moves, setMoves] = useState<Move[]>([]);

  async function load() {
    setLoading(true);
    const params = new URLSearchParams();
    if (query) params.set('q', query);
    if (lowOnly) params.set('low_only', '1');
    try {
      const result = await api.stock(params.toString() ? `?${params}` : '');
      setRows(result.items);
      setSummary(result.summary);
    } finally {
      setLoading(false);
    }
  }

  useEffect(() => {
    void load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [lowOnly]);

  const totals = useMemo(() => {
    const weight = rows.filter((row) => row.base_unit === 'gram').reduce((sum, row) => sum + row.quantity, 0);
    const pieces = rows.filter((row) => row.base_unit === 'piece').reduce((sum, row) => sum + row.quantity, 0);
    return { weight, pieces };
  }, [rows]);

  function openEditor(row: StockRow) {
    setEditing(row);
    setEditValue(trim(row.quantity));
    setEditReason(row.quantity === 0 ? 'opening' : 'adjustment');
    setEditNote('');
    setError(null);
  }

  async function save() {
    if (!editing) return;
    setError(null);
    try {
      const result = await api.setStock(editing.id, Number(editValue), editReason, editNote || undefined);
      setSaved(`تم تحديث «${editing.name}» إلى ${quantity(result.quantity, editing.base_unit)}.`);
      setEditing(null);
      await load();
      setTimeout(() => setSaved(null), 4000);
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : 'مش قادر أحفظ.');
    }
  }

  async function showMoves(row: StockRow) {
    setMovesFor(row);
    const result = await api.moves(row.id);
    setMoves(result.data);
  }

  return (
    <>
      <div className="page-head">
        <div>
          <h1 className="page-title">المخزون</h1>
          <p className="page-sub">الرقم اللي هنا هو اللي بيبيع أونلاين وفي المحل. مفيش مصدر تاني.</p>
        </div>
        <button className="btn" onClick={() => void load()}>تحديث</button>
      </div>

      <div className="stats">
        <div className="stat">
          <div className="stat-label">أصناف</div>
          <div className="stat-value">{num(summary.products)}</div>
        </div>
        <div className="stat">
          <div className="stat-label">خلص</div>
          <div className="stat-value" style={{ color: 'var(--danger)' }}>{num(summary.out)}</div>
        </div>
        <div className="stat">
          <div className="stat-label">قرب يخلص</div>
          <div className="stat-value" style={{ color: 'var(--warn)' }}>{num(summary.low)}</div>
        </div>
        <div className="stat">
          <div className="stat-label">إجمالي المتاح</div>
          <div className="stat-value" style={{ fontSize: 19 }}>
            {quantity(totals.weight, 'gram')} <span className="muted">·</span> {quantity(totals.pieces, 'piece')}
          </div>
          <div className="stat-hint">أوزان · قطع</div>
        </div>
      </div>

      {saved && <div className="alert alert-ok">{saved}</div>}
      {error && <div className="alert alert-error">{error}</div>}

      <div className="card">
        <div className="toolbar">
          <input
            type="search"
            placeholder="ابحث باسم الصنف…"
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            onKeyDown={(event) => event.key === 'Enter' && void load()}
          />
          <button className="btn btn-sm" onClick={() => void load()}>بحث</button>
          <label style={{ display: 'flex', alignItems: 'center', gap: 7, fontSize: 13.5 }}>
            <input type="checkbox" checked={lowOnly} onChange={(event) => setLowOnly(event.target.checked)} />
            اللي قرب يخلص بس
          </label>
          <span className="muted" style={{ marginRight: 'auto', fontSize: 13 }}>{rows.length} صنف</span>
        </div>

        <div className="table-wrap">
          <table className="cards">
            <thead>
              <tr>
                <th>الصنف</th>
                <th className="hide-sm">القسم</th>
                <th>الوحدة</th>
                <th>المتاح</th>
                <th className="hide-sm">حد التنبيه</th>
                <th>سعر القطاعي</th>
                <th>الحالة</th>
                <th>إجراء</th>
              </tr>
            </thead>
            <tbody>
              {loading && (
                <tr><td colSpan={8} className="spinner">جارٍ تحميل المخزون…</td></tr>
              )}

              {!loading && rows.length === 0 && (
                <tr>
                  <td colSpan={8} style={{ textAlign: 'center', padding: 34, color: 'var(--muted)' }}>
                    مفيش أصناف لسه. ضيف أصنافك من شاشة «الأصناف» أو من «استيراد»، وبعدها أدخل الكميات هنا.
                  </td>
                </tr>
              )}

              {rows.map((row) => (
                <>
                  <tr key={row.id}>
                    <td data-label="الصنف">
                      <div className="name-cell">
                        <div className="avatar">{row.name.slice(0, 1)}</div>
                        <div>
                          <div style={{ fontWeight: 600 }}>{row.name}</div>
                          <div className="pill-mode">
                            {row.sale_mode === 'weight' ? 'بالوزن — ربع/نص/كيلو' : 'بالقطعة'}
                            {row.sku ? ` · ${row.sku}` : ''}
                          </div>
                        </div>
                      </div>
                    </td>
                    <td className="hide-sm muted" data-label="القسم">{row.category ?? '—'}</td>
                    <td className="muted" data-label="الوحدة">{row.base_unit === 'gram' ? 'جرام' : 'قطعة'}</td>
                    <td className="num" style={{ fontSize: 15 }} data-label="المتاح">{quantity(row.quantity, row.base_unit)}</td>
                    <td className="hide-sm muted" data-label="حد التنبيه">{row.low_stock_threshold ? trim(row.low_stock_threshold) : '—'}</td>
                    <td className="muted price" data-label="سعر القطاعي">{money(row.retail_price)}</td>
                    <td data-label="الحالة">
                      {row.quantity <= 0 ? (
                        <span className="chip chip-out">خلص</span>
                      ) : row.is_low ? (
                        <span className="chip chip-low">قرب يخلص</span>
                      ) : (
                        <span className="chip chip-ok">متاح</span>
                      )}
                    </td>
                    <td data-label="إجراء">
                      <div className="row-actions">
                        <button className="btn btn-sm" onClick={() => openEditor(row)}>تعديل الكمية</button>
                        <button className="btn btn-sm btn-ghost" onClick={() => void showMoves(row)}>السجل</button>
                      </div>
                    </td>
                  </tr>

                  {editing?.id === row.id && (
                    <tr className="editor-row">
                      <td colSpan={8}>
                        <div className="grid-3" style={{ alignItems: 'end' }}>
                          <div className="field">
                            <label>الكمية الجديدة ({row.base_unit === 'gram' ? 'جرام' : 'قطعة'})</label>
                            <input
                              type="number"
                              min="0"
                              step={row.base_unit === 'gram' ? '50' : '1'}
                              value={editValue}
                              onChange={(event) => setEditValue(event.target.value)}
                              autoFocus
                            />
                          </div>
                          <div className="field">
                            <label>السبب</label>
                            <select value={editReason} onChange={(event) => setEditReason(event.target.value)}>
                              <option value="opening">رصيد افتتاحي</option>
                              <option value="purchase">مشتريات</option>
                              <option value="adjustment">تسوية جرد</option>
                              <option value="damaged">تالف</option>
                            </select>
                          </div>
                          <div className="field">
                            <label>ملاحظة (اختياري)</label>
                            <input value={editNote} onChange={(event) => setEditNote(event.target.value)} placeholder="مثال: جرد آخر الشهر" />
                          </div>
                        </div>
                        <div style={{ display: 'flex', gap: 8, marginTop: 12 }}>
                          <button className="btn btn-primary btn-sm" onClick={() => void save()}>حفظ</button>
                          <button className="btn btn-sm btn-ghost" onClick={() => setEditing(null)}>إلغاء</button>
                        </div>
                      </td>
                    </tr>
                  )}
                </>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {movesFor && (
        <div className="card" style={{ marginTop: 18 }}>
          <div className="card-head">
            <h2 className="card-title">سجل حركات «{movesFor.name}»</h2>
            <button className="btn btn-sm btn-ghost" onClick={() => setMovesFor(null)}>إغلاق</button>
          </div>
          <div className="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>التاريخ</th>
                  <th>الحركة</th>
                  <th>بعد الحركة</th>
                  <th>السبب</th>
                  <th>أوردر</th>
                </tr>
              </thead>
              <tbody>
                {moves.length === 0 && (
                  <tr><td colSpan={5} className="spinner">مفيش حركات على الصنف ده.</td></tr>
                )}
                {moves.map((move) => (
                  <tr key={move.id}>
                    <td className="muted">{new Date(move.created_at).toLocaleString('ar-EG')}</td>
                    <td className="num" style={{ color: move.delta < 0 ? 'var(--danger)' : 'var(--ok)' }}>
                      {move.delta > 0 ? '+' : ''}{trim(move.delta)}
                    </td>
                    <td className="num">{trim(move.quantity_after)}</td>
                    <td>{REASON_LABELS[move.reason] ?? move.reason}</td>
                    <td className="muted">{move.order_number ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}
    </>
  );
}
