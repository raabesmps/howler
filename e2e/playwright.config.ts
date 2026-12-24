import { defineConfig, devices } from '@playwright/test'

/*
 * End-to-end tests: a real browser against the real frontend, the real Laravel API and a real PostgreSQL.
 *
 * The backend is started by the caller (CI: PHP built-in server; locally: `scripts/e2e-backend.sh`, which runs it in
 * Docker with the voice turned off and the rate limits raised). This config builds and serves only the frontend and forwards /api
 * to the backend, so the browser, as in production, only ever talks to one origin.
 *
 * There is no OpenAI key in these runs, so howlers have no server voice and the browser's own voice reads them: that is
 * the fallback path, and it keeps the suite free and deterministic.
 */
const PORT = Number(process.env.E2E_PORT ?? 4173)
const API = process.env.E2E_API_TARGET ?? 'http://localhost:8000'
const CRITICAL = process.env.E2E_ALL ? /.*/ : /@critical/

export default defineConfig({
  testDir: './tests',
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: false, // one backend, one database, one IP: keep the order predictable
  workers: 1,
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? [['github'], ['html', { open: 'never' }]] : [['list']],
  use: {
    baseURL: `http://localhost:${PORT}`,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },
  /*
   * Three engines. Chromium runs everything. WebKit (what every iPhone browser is built on) and Firefox run the critical
   * subset: the tests tagged @critical (the whole journey, single use, sound and mute, reduced motion, keyboard, axe).
   * The rest is the same code in the same page, so a second copy of it would cost time and prove nothing new.
   * The new engines never retry: a retry would hide exactly the engine differences this exists to find. (Chromium keeps its one CI retry.)
   * E2E_ALL=1 runs everything on every engine: for looking for differences, not for CI.
   */
  projects: [
    { name: 'chromium', use: { ...devices['Pixel 7'] } }, // mobile first
    { name: 'webkit', grep: CRITICAL, retries: 0, use: { ...devices['iPhone 15'] } },
    {
      // Playwright's Firefox has no mobile emulation (isMobile is not supported): same phone size and touch, desktop engine.
      name: 'firefox',
      grep: CRITICAL,
      retries: 0,
      use: { ...devices['Pixel 7'], isMobile: false, defaultBrowserType: 'firefox' },
    },
  ],
  webServer: {
    // The production build, not the dev server: it is what ships, and the dev server can reload the page in the middle of a test
    // (it re-optimises dependencies the first time a lazy screen loads), which made tests flaky.
    command: `npm run build && npx vite preview --host localhost --port ${PORT} --strictPort`,
    cwd: '../frontend',
    url: `http://localhost:${PORT}`,
    reuseExistingServer: !process.env.CI,
    timeout: 120_000,
    env: { VITE_API_TARGET: API },
  },
})
