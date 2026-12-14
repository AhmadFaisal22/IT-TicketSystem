import { expect, test, type Locator, type Page } from '@playwright/test'

test.use({ colorScheme: 'dark' })

const panel = 'rgb(34, 48, 68)'
const input = 'rgb(19, 30, 48)'
const secondary = 'rgb(196, 209, 227)'
const muted = 'rgb(174, 191, 212)'

async function mockAdmin(page: Page, data: Record<string, unknown>) {
  const fixtures: Record<string, unknown> = {
    '/api/auth/me': { id: 3, name: 'Operator', role: 'admin', locale: 'en' },
    '/api/notifications/unread-count': { count: 0 },
    ...data,
  }
  await page.route('**/api/**', route => route.fulfill({ json: fixtures[new URL(route.request().url()).pathname] ?? [] }))
}

// Sample the rendered styles, including the placeholder pseudo-element.
// These controls and their backgrounds use opaque sRGB colours.
async function contrast(element: Locator, surface: Locator, placeholder = false) {
  const foreground = await element.evaluate((el, hint) =>
    getComputedStyle(el, hint ? '::placeholder' : null).color, placeholder)
  const background = await surface.evaluate(el => getComputedStyle(el).backgroundColor)
  function luminance(color: string) {
    const [r, g, b] = color.match(/\d+/g)!.map(Number).map(n => n / 255)
      .map(c => c <= 0.04045 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4)
    return 0.2126 * r + 0.7152 * g + 0.0722 * b
  }
  const a = luminance(foreground)
  const b = luminance(background)
  return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05)
}

test('dark sign-in keeps small text legible and respects a saved light preference', async ({ page }) => {
  await page.route('**/api/**', route => route.fulfill({ json: route.request().url().endsWith('/providers') ? { microsoft: false } : [] }))
  await page.goto('/login')
  const card = page.locator('.pw-card')
  const email = page.locator('#email')
  const signIn = page.locator('button[type=submit]')
  const toggle = page.getByRole('button', { name: 'Toggle dark mode' })
  await expect(toggle).toHaveAttribute('aria-pressed', 'true')
  await expect(card).toHaveCSS('background-color', panel)
  await expect(email).toHaveCSS('background-color', input)
  await expect(email).toHaveCSS('font-size', '16px')
  expect(await contrast(email, email, true)).toBeGreaterThanOrEqual(7)
  expect(await contrast(signIn, signIn)).toBeGreaterThanOrEqual(4.5)
  expect(await contrast(page.getByRole('button', { name: '中文' }), card)).toBeGreaterThanOrEqual(7)
  await email.focus()
  await expect(email).toHaveCSS('border-top-color', 'rgb(151, 206, 255)')
  await toggle.click()
  await expect(card).toHaveCSS('background-color', 'rgb(255, 255, 255)')
  await page.reload()
  await expect(toggle).toHaveAttribute('aria-pressed', 'false')
  await expect(page.locator('body')).toHaveCSS('background-color', 'rgb(246, 245, 242)')
  await toggle.click()
  await page.goto('/register')
  await expect(card).toHaveCSS('background-color', panel)
  await expect(page.locator('select')).toHaveCSS('background-color', input)
})

test('dark ticket and inventory lists keep secondary information visible at narrow widths', async ({ page }) => {
  const item = { id: 1, department: { name: 'Operations' }, category: 'hardware', created_at: '2026-04-20T12:00:00Z' }
  const list = { current_page: 1, last_page: 1, total: 1 }
  await mockAdmin(page, {
    '/api/tickets': { ...list, data: [{ ...item, ticket_number: 'TKT-00123', status: 'open', priority: 'high', title: 'Laptop setup' }] },
    '/api/assets': { ...list, data: [{ ...item, asset_tag: 'IT-00123', status: 'assigned', serial_number: 'SN-1234' }] },
  })
  for (const [path, tag] of [['/tickets', 'TKT-00123'], ['/assets', 'IT-00123']]) {
    await page.setViewportSize({ width: 1440, height: 900 })
    await page.goto(path)
    await expect(page.locator('table').getByText(tag)).toBeVisible()
    await expect(page.locator('.pw-list')).toHaveCSS('background-color', panel)
    await expect(page.locator('main input').first()).toHaveCSS('background-color', input)
    await expect(page.locator('th').first()).toHaveCSS('color', secondary)
    if (path === '/tickets') {
      const date = page.locator('td.text-gray-400')
      await expect(date).toHaveCSS('color', muted)
      expect(await contrast(date, page.locator('.pw-list'))).toBeGreaterThanOrEqual(7)
    }
    for (const width of [1024, 375, 320]) {
      await page.setViewportSize({ width, height: 812 })
      await expect(page.locator('.pw-list-cards').getByText(tag)).toBeVisible()
      await expect(page.locator('table')).toBeHidden()
      await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
    }
  }
})

test('dark security log distinguishes invalid filters from normal controls', async ({ page }) => {
  await mockAdmin(page, {
    '/api/admin/security-logs': {
      data: [], counts: {}, actions: {}, results: {}, current_page: 1, last_page: 1,
      total: 0, from: 0, retention_days: 90, export_limit: 5000,
    },
  })
  await page.route(url => url.pathname === '/api/admin/security-logs' && url.searchParams.has('ip'),
    route => route.fulfill({ status: 422, json: { errors: { ip: ['Invalid IP'] } } }))
  await page.goto('/admin/security-logs')
  const ip = page.getByPlaceholder('IPv4 or IPv6')
  const apply = page.getByRole('button', { name: 'Apply filters' })
  await expect(apply).toHaveCSS('background-color', panel)
  await expect(ip).toHaveCSS('background-color', input)
  await ip.fill('invalid')
  await apply.click()
  await expect(ip).toHaveAttribute('aria-invalid', 'true')
  await expect(ip).toHaveCSS('border-top-color', 'rgb(255, 161, 152)')
  await expect(page.getByRole('alert')).toHaveCSS('color', 'rgb(255, 161, 152)')
})

test('dashboard charts follow a live theme switch and metrics fit on mobile', async ({ page }) => {
  await mockAdmin(page, {
    '/api/dashboard/stats': { status_counts: { open: 3, closed: 2 }, priority_counts: { high: 3 } },
    '/api/dashboard/sla': { overall_compliance: 95 },
  })
  await page.goto('/')
  const label = page.locator('.apexcharts-datalabel-label').first()
  const toggle = page.getByRole('button', { name: 'Toggle dark mode' })
  await expect(label).toHaveCSS('fill', secondary)
  await toggle.click()
  await expect(label).toHaveCSS('fill', 'rgb(87, 83, 78)')
  await toggle.click()
  await expect(label).toHaveCSS('fill', secondary)
  await page.setViewportSize({ width: 320, height: 740 })
  const compliance = page.getByText('95%', { exact: true })
  await expect(compliance).toBeVisible()
  expect(await compliance.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true)
})
