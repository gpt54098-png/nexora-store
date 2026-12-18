import { useState } from 'react';
import { api } from '../api';

type Analysis = Awaited<ReturnType<typeof api.previewImport>>;

export default function Import() {
  const [file, setFile] = useState<File | null>(null);
  const [analysis, setAnalysis] = useState<Analysis | null>(null);
  const [result, setResult] = useState<any | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function preview(selected: File) {
    setBusy(true);
    setError(null);
    setResult(null);
    try {
      setAnalysis(await api.previewImport(selected));
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : 'مش قادر أقرأ الملف.');
      setAnalysis(null);
    } finally {
      setBusy(false);
    }
  }

  async function commit() {
    if (!file) return;
    setBusy(true);
    setError(null);
    try {
      const response = await api.commitImport(file);
      setResult(response.import);
      setAnalysis(null);
      setFile(null);
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : 'مش قادر أنفذ الاستيراد.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <>
      <div className="page-head">
        <div>
          <h1 className="page-title">استيراد أصناف</h1>
          <p className="page-sub">CSV أو Excel. بتشوف المعاينة الأول: كام هيدخل، كام هيتحدث، وكام هيفشل وليه.</p>
        </div>
      </div>

      {error && <div className="alert alert-error">{error}</div>}

      <div className="card form-card" style={{ marginBottom: 18 }}>
        <div className="alert alert-info">
          الأعمدة المقبولة: الاسم · نوع البيع (قطعة/وزن) · سعر القطاعي · سعر الجملة · المخزون · القسم · سعر البوكس · سعر الكرتونة.
          المطابقة بالاسم بعد تطبيع عربي، والموجود بيتحدث — مفيش مسح لأي صنف.
        </div>
        <input
          type="file"
          accept=".csv,.txt,.xlsx,.xls"
          onChange={(event) => {
            const selected = event.target.files?.[0] ?? null;
            setFile(selected);
            setResult(null);
            if (selected) void preview(selected);
          }}
        />
      </div>

      {busy && <div className="spinner">جارٍ التحقق من الملف…</div>}

      {analysis && (
        <>
          <div className="stats">
            <div className="stat"><div className="stat-label">صفوف</div><div className="stat-value">{analysis.summary.total}</div></div>
            <div className="stat"><div className="stat-label">هتتضاف</div><div className="stat-value" style={{ color: 'var(--ok)' }}>{analysis.summary.create}</div></div>
            <div className="stat"><div className="stat-label">هتتحدث</div><div className="stat-value">{analysis.summary.update}</div></div>
            <div className="stat"><div className="stat-label">هتفشل</div><div className="stat-value" style={{ color: 'var(--danger)' }}>{analysis.summary.error}</div></div>
          </div>

          <div className="card">
            <div className="card-head">
              <h2 className="card-title">معاينة قبل الحفظ</h2>
              <button className="btn btn-primary" onClick={() => void commit()} disabled={busy}>
                تنفيذ الاستيراد
              </button>
            </div>
            <div className="table-wrap">
              <table>
                <thead>
                  <tr>
                    <th>السطر</th>
                    <th>الصنف</th>
                    <th>النتيجة</th>
                    <th>ملاحظات</th>
                  </tr>
                </thead>
                <tbody>
                  {analysis.rows.map((row: any) => (
                    <tr key={row.line}>
                      <td className="num">{row.line}</td>
                      <td style={{ fontWeight: 600 }}>{row.name || '—'}</td>
                      <td>
                        <span className={`chip ${row.action === 'error' ? 'chip-out' : row.action === 'update' ? 'chip-low' : 'chip-ok'}`}>
                          {row.action === 'error' ? 'هيفشل' : row.action === 'update' ? 'تحديث' : 'جديد'}
                        </span>
                      </td>
                      <td className="muted" style={{ fontSize: 13 }}>{row.messages.join(' ')}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </div>
        </>
      )}

      {result && (
        <div className="alert alert-ok">
          تم الاستيراد: {result.created_rows} صنف جديد، {result.updated_rows} تحديث، {result.failed_rows} فشل — من إجمالي {result.total_rows} صف.
        </div>
      )}
    </>
  );
}
