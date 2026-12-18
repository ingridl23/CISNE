import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

// Vite compila solo el CSS de Tailwind (panel admin y páginas de login).
// Los demás CSS/JS del sitio están escritos a mano en public/css y public/js.
//
//   npm run dev    → servidor de desarrollo con recarga automática
//   npm run build  → genera public/build/ (se sube al repo: Hostinger no tiene Node)
export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css'],
            refresh: true,
        }),
    ],
});
