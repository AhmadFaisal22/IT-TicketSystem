import { defineConfig } from '@playwright/test'
import { randomBytes, randomUUID } from 'node:crypto'
import { join } from 'node:path'
import { tmpdir } from 'node:os'
import base from './playwright.config'

// Isolate the HTTP test from the developer's cached config and database.
// The Playwright coordinator passes this environment to its workers.
const api = 'http://127.0.0.1:8793'
const origin = 'http://127.0.0.1:4173'
const database = join(tmpdir(), 'helpdesk-browser-' + randomUUID() + '.sqlite')
process.env.HELPDESK_BROWSER_PASSWORD ??= randomBytes(24).toString('hex')

export default defineConfig({
  ...base,
  testMatch: ['auth.spec.ts', 'theme.spec.ts', 'feedback.spec.ts', 'session.spec.ts'],
  workers: 1,
  metadata: { browserDatabase: database },
  webServer: [
    {
      cwd: '../it-helpdesk-backend',
      command: 'php tests/Support/prepare-browser.php && php -S 127.0.0.1:8793 -t public public/index.php',
      url: api + '/api/auth/providers',
      env: {
        APP_ENV: 'browser-test', APP_DEBUG: 'false', APP_URL: origin, FRONTEND_URL: origin,
        APP_KEY: 'base64:' + randomBytes(32).toString('base64'),
        APP_CONFIG_CACHE: database + '.config', APP_ROUTES_CACHE: database + '.routes',
        DB_URL: '', DB_CONNECTION: 'sqlite', DB_DATABASE: database,
        CACHE_STORE: 'database', QUEUE_CONNECTION: 'sync', MAIL_MAILER: 'array',
        SESSION_DRIVER: 'database', SESSION_DOMAIN: 'null', SESSION_SECURE_COOKIE: 'false',
        SESSION_COOKIE: 'it_helpdesk_session', SANCTUM_STATEFUL_DOMAINS: '127.0.0.1:4173',
        HELPDESK_BROWSER_PASSWORD: process.env.HELPDESK_BROWSER_PASSWORD,
      },
    },
    {
      command: 'npm run preview -- --host 127.0.0.1 --port 4173 --strictPort',
      url: origin,
      env: { VITE_API_TARGET: api },
    },
  ],
  globalTeardown: './tests/remove-browser-database.ts',
})
