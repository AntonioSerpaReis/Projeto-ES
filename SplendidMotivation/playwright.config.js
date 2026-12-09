import { defineConfig, devices } from '@playwright/test';

// Corre no serviço "playwright" do docker-compose.yml (perfil e2e):
//   docker compose run --rm playwright
// Dentro do contentor, "localhost" é encaminhado para o host (host.docker.internal),
// onde estão publicadas a app (8000) e o Vite (5173). Assim o APP_URL e o public/hot
// do Vite funcionam no browser de teste tal como no browser do programador.
// PLAYWRIGHT_HOST_MAP=e2e-app manda o "localhost" direto ao contentor pela rede do Docker: o caminho
// pelo host (host.docker.internal) às vezes degrada-se no Docker Desktop e os assets ficam pendurados.
const inDocker = process.env.PLAYWRIGHT_IN_DOCKER === 'true';
const hostMap = process.env.PLAYWRIGHT_HOST_MAP || 'host.docker.internal';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 2 : 0,
    reporter: [['list'], ['html', { open: 'never' }]],
    // O Vite em dev compila cada página na primeira visita (a do detalhe traz o FullCalendar).
    expect: { timeout: 10_000 },
    use: {
        baseURL: process.env.E2E_BASE_URL || 'http://localhost:8000',
        locale: 'pt-PT',
        trace: 'on-first-retry',
        launchOptions: inDocker
            ? { args: [`--host-resolver-rules=MAP localhost ${hostMap}`] }
            : {},
    },
    projects: [
        {
            name: 'desktop',
            use: { ...devices['Desktop Chrome'], viewport: { width: 1440, height: 900 } },
        },
        {
            name: 'tablet',
            use: { ...devices['Desktop Chrome'], viewport: { width: 768, height: 1024 } },
        },
        {
            name: 'mobile',
            use: { ...devices['Desktop Chrome'], viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true },
        },
    ],
});
