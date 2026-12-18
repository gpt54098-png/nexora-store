import { useState } from 'react';
import { api, setToken, type User } from '../api';

export default function Login({ onLogin }: { onLogin: (user: User) => void }) {
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(event: React.FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      const result = await api.login(email, password);
      setToken(result.token);
      onLogin(result.user);
    } catch (problem) {
      setError(problem instanceof Error ? problem.message : 'مش قادر أسجّل الدخول.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="login-wrap">
      <form className="login-card" onSubmit={submit}>
        <div className="brand-mark">N</div>
        <h1>NEXORA Store</h1>
        <p>دخول لوحة إدارة المتجر والمخزون.</p>

        {error && <div className="alert alert-error">{error}</div>}

        <div style={{ display: 'grid', gap: 14 }}>
          <div className="field">
            <label htmlFor="email">البريد الإلكتروني</label>
            <input id="email" type="email" value={email} onChange={(e) => setEmail(e.target.value)} required />
          </div>
          <div className="field">
            <label htmlFor="password">كلمة السر</label>
            <input id="password" type="password" value={password} onChange={(e) => setPassword(e.target.value)} required />
          </div>
          <button className="btn btn-primary" disabled={busy} type="submit">
            {busy ? 'جارٍ الدخول…' : 'دخول'}
          </button>
        </div>
      </form>
    </div>
  );
}
