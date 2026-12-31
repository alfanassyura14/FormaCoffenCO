import { createRoot } from 'react-dom/client';
import '@fontsource/gloock';
import '@fontsource/montserrat/latin-900.css';
import '@fontsource-variable/archivo/wdth.css';
import '../css/app.css';
import { applyTheme } from './lib.js';
import App from './App.jsx';

applyTheme();
matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => applyTheme());
createRoot(document.getElementById('root')).render(<App />);
