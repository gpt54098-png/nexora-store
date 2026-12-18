import { createRoot } from 'react-dom/client';
import StoreApp from './store/StoreApp';
import './design/fonts/fonts.css';
import './design/tokens.css';
import './design/base.css';
import './design/store.css';

createRoot(document.getElementById('root')!).render(<StoreApp />);
