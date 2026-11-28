import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import { fileURLToPath } from 'node:url';

// Testes de componentes React (Vitest + Testing Library). Os E2E ficam em tests/e2e (Playwright).
export default defineConfig({
    plugins: [react()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    test: {
        environment: 'jsdom',
        globals: true,
        setupFiles: ['./tests/js/setup.js'],
        include: ['resources/js/**/*.test.{js,jsx}', 'tests/js/**/*.test.{js,jsx}'],
        css: false,
    },
});
