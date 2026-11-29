import { defineConfig } from 'vite';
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
    server: inDocker
        ? {
              host: '0.0.0.0',
              port: 5173,
              strictPort: true,
              hmr: { host: 'localhost' },
              // A app pode ser aberta em localhost:8000 ou em lvh.me:8000 (domínio que aponta para
              // 127.0.0.1; evita o ecrã "Authorize App" do Auth0, que é obrigatório em localhost).
              cors: { origin: /^https?:\/\/(localhost|127\.0\.0\.1|lvh\.me)(:\d+)?$/ },
              watch: {
                  usePolling: true,
                  interval: 300,
                  ignored: ['**/vendor/**', '**/storage/**', '**/tests/e2e/**'],
              },
          }
        : undefined,
});
