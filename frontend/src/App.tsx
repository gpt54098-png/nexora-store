import { useEffect, useState } from 'react';
import { api, hasToken, setToken, type User } from './api';
import Login from './pages/Login';
import Dashboard from './pages/Dashboard';
import Stock from './pages/Stock';
import Products from './pages/Products';
import Orders from './pages/Orders';
import Import from './pages/Import';
import Settings from './pages/Settings';
import StoreApp from './store/StoreApp';
import TraderPortal from './pages/TraderPortal';

type View = 'dashboard' | 'stock' | 'products' | 'orders' | 'import' | 'settings';

const NAV: { key: View; label: string; icon: string }[] = [
  { key: 'dashboard', label: 'لوحة التحكم', icon: '▦' },
  { key: 'stock', label: 'المخزون', icon: '▤' },
  { key: 'products', label: 'الأصناف', icon: '◈' },
  { key: 'orders', label: 'الأوردرات', icon: '☰' },
  { key: 'import', label: 'استيراد', icon: '⇪' },
  { key: 'settings', label: 'إعدادات المتجر', icon: '⚙' },
];

export default function App() {
  const [user, setUser] = useState<User | null>(null);
  const [view, setView] = useState<View>('stock');
  const [booting, setBooting] = useState(true);
  const [demo, setDemo] = useState(false);

  useEffect(() => {
    if (!hasToken()) {
      setBooting(false);
      return;
    }
    api
      .me()
      .then((result) => {
        setUser(result.user);
        api.dashboard().then((summary) => setDemo(Boolean((summary as any).demo))).catch(() => undefined);
      })
      .catch(() => setToken(null))
      .finally(() => setBooting(false));
  }, []);

  // The shop is what a customer opens: a bare link must not land on the admin
  // login. / goes to the storefront, /admin (and any other path) is the console.
  if (window.location.pathname === '/') {
    window.location.replace('/store');
    return <div className="spinner">جارٍ التحميل…</div>;
  }

  if (window.location.pathname.startsWith('/store')) {
    return <StoreApp />;
  }

  if (user?.role === 'trader') {
    return <TraderPortal />;
  }

  if (booting) return <div className="spinner">جارٍ التحميل…</div>;

  if (!user) {
    return (
      <Login
        onLogin={(logged) => {
          setUser(logged);
          setView('stock');
        }}
      />
    );
  }

  return (
    <div className="shell">
      <aside className="sidebar">
        <div className="brand">
          <div className="brand-mark">N</div>
          <div>
            <div className="brand-name">NEXORA Store</div>
            <div className="brand-sub">لوحة إدارة المتجر</div>
          </div>
        </div>

        {NAV.map((item) => (
          <button
            key={item.key}
            className={`nav-item ${view === item.key ? 'active' : ''}`}
            onClick={() => setView(item.key)}
          >
            <span className="nav-icon">{item.icon}</span>
            {item.label}
          </button>
        ))}

        <div className="sidebar-footer" style={{ marginTop: 'auto', padding: '12px 10px 0', fontSize: 12, color: '#7d93ab' }}>
          <div style={{ color: '#fff', fontWeight: 600, marginBottom: 2 }}>{user.name}</div>
          <div>{user.role === 'owner' ? 'صاحب الشركة' : user.role}</div>
          <button
            className="nav-item"
            style={{ padding: '8px 0', color: '#8ea3ba' }}
            onClick={() => {
              api.login; // keep the api module referenced
              setToken(null);
              setUser(null);
            }}
          >
            <span className="nav-icon">↩</span> خروج
          </button>
        </div>
      </aside>

      <main className="main">
        {demo && (
          <div className="demo-banner">
            بيانات تجريبية للعرض فقط — مش بيانات عميل حقيقي. الأرقام والأسعار هنا أمثلة.
          </div>
        )}
        {view === 'dashboard' && <Dashboard onGoStock={() => setView('stock')} onGoOrders={() => setView('orders')} />}
        {view === 'stock' && <Stock />}
        {view === 'products' && <Products />}
        {view === 'orders' && <Orders />}
        {view === 'import' && <Import />}
        {view === 'settings' && <Settings />}
      </main>
    </div>
  );
}
