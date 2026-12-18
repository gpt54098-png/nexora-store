import { useEffect, useState } from 'react';
import { CartProvider } from './cart';
import { CartDrawer } from './parts';
import Home from './Home';
import Catalog from './Catalog';
import CartPage from './CartPage';
import CheckoutPage from './CheckoutPage';
import ProductPage from './ProductPage';
import Orders from './Orders';
import Account from './Account';
import PolicyPage from './PolicyPage';

/** /store, /store/catalog, /store/product/:id — one small router, no dependency. */
export default function StoreApp() {
  const [path, setPath] = useState(window.location.pathname);

  // The dashboard stylesheet pins html/body to 100% height with its own scroll
  // container; the storefront needs the window to scroll normally.
  useEffect(() => {
    document.body.classList.add('store-mode');
    return () => document.body.classList.remove('store-mode');
  }, []);

  useEffect(() => {
    const onPop = () => setPath(window.location.pathname);
    window.addEventListener('popstate', onPop);
    return () => window.removeEventListener('popstate', onPop);
  }, []);

  const productMatch = path.match(/^\/store\/product\/(\d+)/);
  const policyMatch = path.match(/^\/store\/policies\/([a-z]+)/);

  return (
    <div className="store-root">
      <CartProvider>
        {policyMatch ? (
          <PolicyPage page={policyMatch[1] as 'shipping' | 'returns' | 'wholesale' | 'pricing'} />
        ) : productMatch ? (
          <ProductPage id={Number(productMatch[1])} />
        ) : path.startsWith('/store/cart') ? (
          <CartPage />
        ) : path.startsWith('/store/checkout') ? (
          <CheckoutPage />
        ) : path.startsWith('/store/catalog') ? (
          <Catalog />
        ) : path.startsWith('/store/orders') ? (
          <Orders />
        ) : path.startsWith('/store/account') ? (
          <Account />
        ) : (
          <Home />
        )}
        <CartDrawer />
      </CartProvider>
    </div>
  );
}
