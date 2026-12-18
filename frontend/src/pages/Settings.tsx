import { useEffect, useState } from 'react';
import { api, ApiError } from '../api';

type Zone = { id: number; name: string; fee: number; free_over: number | null; min_order: number; delivery_time: string | null };

type Field = {
  key: 'phone' | 'whatsapp' | 'vodafone_cash' | 'instapay';
  label: string;
  hint: string;
  turnsOn: string;
};

/**
 * هوية المتجر — بلال بيكتب الأرقام هنا، والمتجر بيتغيّر على طول.
 * كل حقل مكتوب جنبه إيه اللي بيتفتح لما يتسجل، عشان يشوف النتيجة قبل ما يكتب.
 */
const FIELDS: Field[] = [
  {
    key: 'phone',
    label: 'رقم تليفون المتجر',
    hint: 'بيظهر في فوتر المتجر كرقم للاتصال.',
    turnsOn: 'لو فاضي: بلوك «تواصل» في الفوتر مابيظهرش خالص.',
  },
  {
    key: 'whatsapp',
    label: 'رقم واتساب الطلبات',
    hint: 'بيظهر في الفوتر، وبيشغّل زرار «اطلب حساب تاجر».',
    turnsOn: 'لو اتسجل: زرار حساب التاجر يرجع، وأوردرات الدفع عند الاستلام تتسجل بقناة تأكيد واتساب.',
  },
  {
    key: 'vodafone_cash',
    label: 'رقم فودافون كاش',
    hint: 'بيظهر كطريقة دفع في صفحة الدفع.',
    turnsOn: 'لو اتسجل: «فودافون كاش» تظهر للعميل كطريقة دفع متاحة.',
  },
  {
    key: 'instapay',
    label: 'رقم إنستاباي',
    hint: 'بيظهر كطريقة دفع في صفحة الدفع.',
    turnsOn: 'لو اتسجل: «إنستاباي» تظهر للعميل كطريقة دفع متاحة.',
  },
];

export default function Settings() {
  const [values, setValues] = useState<Record<string, string>>({});
  const [zones, setZones] = useState<Zone[]>([]);
  const [channel, setChannel] = useState<string | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saved, setSaved] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .storeSettings()
      .then((result) => {
        setValues({
          phone: result.settings.phone ?? '',
          whatsapp: result.settings.whatsapp ?? '',
          vodafone_cash: result.settings.vodafone_cash ?? '',
          instapay: result.settings.instapay ?? '',
        });
        setZones(result.zones);
        setChannel(result.confirmation_channel);
      })
      .catch(() => undefined)
      .finally(() => setLoading(false));
  }, []);

  async function save() {
    setBusy(true);
    setErrors({});
    setSaved(null);

    const times: Record<number, string | null> = {};
    zones.forEach((zone) => { times[zone.id] = zone.delivery_time ?? ''; });

    try {
      const result = await api.saveStoreSettings({
        phone: values.phone || null,
        whatsapp: values.whatsapp || null,
        vodafone_cash: values.vodafone_cash || null,
        instapay: values.instapay || null,
        delivery_times: times,
      });
      setSaved(result.message);
      setChannel(result.confirmation_channel);
      const fresh = await api.storeSettings();
      setZones(fresh.zones);
    } catch (caught) {
      if (caught instanceof ApiError && caught.errors) setErrors(caught.errors);
      else setSaved(caught instanceof Error ? caught.message : 'حصل خطأ.');
    } finally {
      setBusy(false);
    }
  }

  if (loading) return <div className="spinner">جارٍ التحميل…</div>;

  return (
    <div className="page">
      <header className="page-head">
        <h1>إعدادات المتجر</h1>
        <p>الأرقام ومواعيد التوصيل اللي العميل بيشوفها. أي تغيير بيظهر في المتجر على طول — من غير rebuild ولا deploy.</p>
      </header>

      <section className="card">
        <h2>أرقام المتجر</h2>
        {FIELDS.map((field) => (
          <div className="field" key={field.key}>
            <label htmlFor={`set-${field.key}`}>{field.label}</label>
            <input
              id={`set-${field.key}`}
              value={values[field.key] ?? ''}
              placeholder="01xxxxxxxxx"
              inputMode="tel"
              dir="ltr"
              onChange={(event) => setValues({ ...values, [field.key]: event.target.value.trim() })}
            />
            <p className="hint">{field.hint}</p>
            <p className="hint hint--effect">{field.turnsOn}</p>
            {errors[field.key] && <p className="hint hint--error">{errors[field.key]}</p>}
          </div>
        ))}

        <p className="hint">
          قناة تأكيد أوردرات الدفع عند الاستلام: {channel === 'whatsapp' ? 'واتساب' : 'مش متحددة — محتاج رقم واتساب'}
        </p>
      </section>

      <section className="card">
        <h2>مواعيد التوصيل</h2>
        <p className="hint">اللي بيتكتب هنا بيظهر في جدول التوصيل وفي صفحة «الشحن والتوصيل».</p>
        {zones.map((zone) => (
          <div className="field" key={zone.id}>
            <label htmlFor={`zone-${zone.id}`}>{zone.name}</label>
            <input
              id={`zone-${zone.id}`}
              value={zone.delivery_time ?? ''}
              placeholder="مثال: نفس اليوم"
              onChange={(event) => {
                const next = zones.map((item) => item.id === zone.id ? { ...item, delivery_time: event.target.value } : item);
                setZones(next);
              }}
            />
            {errors[`delivery_times.${zone.id}`] && (
              <p className="hint hint--error">{errors[`delivery_times.${zone.id}`]}</p>
            )}
          </div>
        ))}
      </section>

      <div className="actions">
        <button className="btn btn--primary" type="button" onClick={save} disabled={busy}>
          {busy ? 'بنحفظ…' : 'احفظ'}
        </button>
        {saved && <span className="hint">{saved}</span>}
      </div>
    </div>
  );
}
