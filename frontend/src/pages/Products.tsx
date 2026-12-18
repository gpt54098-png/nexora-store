import { useEffect, useState } from 'react';
import { api } from '../api';
import { money, num } from '../format';

const EMPTY = {
  name: '',
  sale_mode: 'piece',
  category_id: '',
  retail_price: '',
  wholesale_price: '',
  box_quantity: '',
  box_price: '',
  carton_quantity: '',
  carton_price: '',
  low_stock_threshold: '',
};

export default function Products() {
  const [form, setForm] = useState<Record<string, string>>({ ...EMPTY });
  const [categories, setCategories] = useState<{ id: number; name: string }[]>([]);
  const [products, setProducts] = useState<any[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [saved, setSaved] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function load() {
    const [list, cats] = await Promise.all([api.products(), api.categories()]);
    setProducts(list.data);
    setCategories(cats.categories);
  }

  useEffect(() => {
    void load();
  }, []);

  function set(field: string, value: string) {
    setForm((current) => ({ ...current, [field]: value }));
  }

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    setSaved(null);
    try {
      const payload: Record<string, unknown> = {
        name: form.name,
        sale_mode: form.sale_mode,
      };
      for (const key of ['category_id', 'retail_price', 'wholesale_price', 'box_quantity', 'box_price', 'carton_quantity', 'carton_price', 'low_stock_threshold']) {
        if (form[key] !== '') payload[key] = Number(form[key]);
      }
      await api.createProduct(payload);
      setSaved(`تم إضافة «${form.name}». المخزون بيبدأ صفر — أدخل الكمية من شاشة المخزون.`);
      setForm({ ...EMPTY, sale_mode: form.sale_mode });
      await load();
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : 'مش قادر أضيف الصنف.');
    } finally {
      setBusy(false);
    }
  }

  const weight = form.sale_mode === 'weight';

  return (
    <>
      <div className="page-head">
        <div>
          <h1 className="page-title">الأصناف</h1>
          <p className="page-sub">الأسعار والأوزان بتتسجل هنا مرة واحدة، والبيع بيقرأ منها.</p>
        </div>
      </div>

      {error && <div className="alert alert-error">{error}</div>}
      {saved && <div className="alert alert-ok">{saved}</div>}

      <form className="card form-card" onSubmit={submit} style={{ marginBottom: 18 }}>
        <h2 className="card-title" style={{ marginBottom: 14 }}>صنف جديد</h2>

        <div className="grid-3">
          <div className="field">
            <label>اسم الصنف *</label>
            <input value={form.name} onChange={(event) => set('name', event.target.value)} required placeholder="مثال: شيكولاتة بالبندق" />
          </div>
          <div className="field">
            <label>طريقة البيع *</label>
            <select value={form.sale_mode} onChange={(event) => set('sale_mode', event.target.value)}>
              <option value="piece">بالقطعة (وبوكس/كرتونة)</option>
              <option value="weight">بالوزن (كيلو / نص / ربع / حر)</option>
            </select>
          </div>
          <div className="field">
            <label>القسم</label>
            <select value={form.category_id} onChange={(event) => set('category_id', event.target.value)}>
              <option value="">بدون قسم</option>
              {categories.map((category) => (
                <option key={category.id} value={category.id}>{category.name}</option>
              ))}
            </select>
          </div>
        </div>

        <div className="grid-3" style={{ marginTop: 14 }}>
          <div className="field">
            <label>{weight ? 'سعر الكيلو (قطاعي)' : 'سعر القطعة (قطاعي)'}</label>
            <input type="number" min="0" step="0.01" value={form.retail_price} onChange={(event) => set('retail_price', event.target.value)} />
          </div>
          <div className="field">
            <label>{weight ? 'سعر الكيلو (جملة)' : 'سعر القطعة (جملة)'}</label>
            <input type="number" min="0" step="0.01" value={form.wholesale_price} onChange={(event) => set('wholesale_price', event.target.value)} />
          </div>
          <div className="field">
            <label>حد التنبيه</label>
            <input type="number" min="0" step="0.5" value={form.low_stock_threshold} onChange={(event) => set('low_stock_threshold', event.target.value)} placeholder={weight ? 'بالجرام' : 'بالقطع'} />
          </div>
        </div>

        <div className="grid-3" style={{ marginTop: 14 }}>
          <div className="field">
            <label>كمية البوكس ({weight ? 'جرام' : 'قطعة'})</label>
            <input type="number" min="0" step="0.5" value={form.box_quantity} onChange={(event) => set('box_quantity', event.target.value)} />
          </div>
          <div className="field">
            <label>سعر البوكس</label>
            <input type="number" min="0" step="0.01" value={form.box_price} onChange={(event) => set('box_price', event.target.value)} />
          </div>
          <div className="field">
            <label>كمية الكرتونة ({weight ? 'جرام' : 'قطعة'})</label>
            <input type="number" min="0" step="0.5" value={form.carton_quantity} onChange={(event) => set('carton_quantity', event.target.value)} />
          </div>
        </div>

        <div className="grid-3" style={{ marginTop: 14 }}>
          <div className="field">
            <label>سعر الكرتونة</label>
            <input type="number" min="0" step="0.01" value={form.carton_price} onChange={(event) => set('carton_price', event.target.value)} />
          </div>
        </div>

        <div style={{ marginTop: 16 }}>
          <button className="btn btn-primary" disabled={busy} type="submit">{busy ? 'جارٍ الحفظ…' : 'إضافة الصنف'}</button>
        </div>
      </form>

      <div className="card">
        <div className="card-head">
          <h2 className="card-title">الأصناف ({products.length})</h2>
        </div>
        <div className="table-wrap">
          <table>
            <thead>
              <tr>
                <th>الصورة</th>
                <th>الصنف</th>
                <th>البيع</th>
                <th>قطاعي</th>
                <th>جملة</th>
                <th className="hide-sm">المخزون</th>
              </tr>
            </thead>
            <tbody>
              {products.length === 0 && (
                <tr><td colSpan={6} style={{ textAlign: 'center', padding: 30, color: 'var(--muted)' }}>مفيش أصناف لسه.</td></tr>
              )}
              {products.map((product) => (
                <tr key={product.id}>
                  <td>
                    <div className="thumb-stack">
                      <label className="thumb-upload" title="الصورة الرئيسية">
                        {product.image_path ? (
                          <img src={product.image_path} alt={product.name} />
                        ) : (
                          <span className="thumb-empty">صورة</span>
                        )}
                        <input
                          type="file"
                          accept="image/*"
                          onChange={async (event) => {
                            const file = event.target.files?.[0];
                            if (!file) return;
                            try {
                              await api.uploadImage(product.id, file);
                              setSaved(`تم تحديث الصورة الرئيسية لـ«${product.name}» (٨٠٠×٨٠٠).`);
                              await load();
                            } catch (problem) {
                              setError(problem instanceof Error ? problem.message : 'مش قادر أرفع الصورة.');
                            }
                          }}
                        />
                      </label>

                      {(product.gallery ?? []).map((path: string) => (
                        <span className="thumb-mini" key={path}>
                          <img src={path} alt="" />
                          <button
                            type="button"
                            title="احذف الصورة"
                            onClick={async () => {
                              try {
                                await api.deleteImage(product.id, path);
                                await load();
                              } catch (problem) {
                                setError(problem instanceof Error ? problem.message : 'مش قادر أحذف الصورة.');
                              }
                            }}
                          >
                            ✕
                          </button>
                        </span>
                      ))}

                      <label className="thumb-add" title="أضف صور للجاليري">
                        +
                        <input
                          type="file"
                          accept="image/*"
                          multiple
                          onChange={async (event) => {
                            const files = Array.from(event.target.files ?? []);
                            if (files.length === 0) return;
                            try {
                              await api.uploadImages(product.id, files);
                              setSaved(`تمت إضافة ${files.length} صورة لـ«${product.name}».`);
                              await load();
                            } catch (problem) {
                              setError(problem instanceof Error ? problem.message : 'مش قادر أرفع الصور.');
                            }
                          }}
                        />
                      </label>
                    </div>
                  </td>
                  <td style={{ fontWeight: 600 }}>{product.name}</td>
                  <td className="muted">{product.sale_mode === 'weight' ? 'بالوزن' : 'بالقطعة'}</td>
                  <td className="muted">{money(product.retail_price)}</td>
                  <td className="muted">{money(product.wholesale_price)}</td>
                  <td className="hide-sm num">{num(product.stock ? product.stock.quantity : 0)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </>
  );
}
