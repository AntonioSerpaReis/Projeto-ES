import { defineConfig } from 'vitest/config';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

// No contentor "vite" (docker-compose.yml): escuta em todas as interfaces, o browser
// liga-se por localhost e o polling substitui os eventos de ficheiros do bind mount.
const inDocker = process.env.VITE_DOCKER === 'true';

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
    ],
    // Pré-otimizadas no arranque: se o Vite as descobrir só ao abrir a página de Pagamento,
    // volta a otimizar a meio da sessão e o browser fica com duas cópias do React.
    optimizeDeps: {
        include: [
            '@stripe/stripe-js',
            '@stripe/react-stripe-js',
            'leaflet',
            'react-leaflet',
            'laravel-echo',
            'pusher-js',
            '@fullcalendar/react',
            '@fullcalendar/react/daygrid',
            '@fullcalendar/react/interaction',
            '@fullcalendar/react/list',
            '@fullcalendar/react/locales/pt',
        ],
    },
    server: inDocker
        ? {
              host: '0.0.0.0',
              port: 5173,
              strictPort: true,
              hmr: { host: 'localhost' },
              watch: {
                  usePolling: true,
                  interval: 300,
                  ignored: ['**/vendor/**', '**/storage/**', '**/tests/e2e/**'],
              },
          }
        : undefined,
    // Testes de componentes React (Vitest + Testing Library). Os E2E ficam em tests/e2e (Playwright).
    test: {
        environment: 'jsdom',
        globals: true,
        setupFiles: ['./tests/js/setup.js'],
        include: ['resources/js/**/*.test.{js,jsx}', 'tests/js/**/*.test.{js,jsx}'],
        css: false,
    },
});
