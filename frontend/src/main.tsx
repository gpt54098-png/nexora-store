import React from 'react';
import { createRoot } from 'react-dom/client';
import App from './App';
import './styles.css';
import './design/fonts/fonts.css';
import './design/tokens.css';
import './design/base.css';
import './design/store.css';

createRoot(document.getElementById('root')!).render(
  <React.StrictMode>
    <App />
  </React.StrictMode>,
);
