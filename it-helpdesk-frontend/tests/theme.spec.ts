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
  const charts: string[] = []
  page.on('request', req => {
    if (/\/charts-[^/]+\.js$/.test(req.url())) charts.push(req.url())
  })
  await page.route('**/api/**', route => route.fulfill({ json: route.request().url().endsWith('/providers') ? { microsoft: false } : [] }))
  await page.goto('/login')
  const card = page.locator('.pw-card')
  const email = page.locator('#email')
  const signIn = page.locator('button[type=submit]')
  const toggle = page.getByRole('button', { name: 'Toggle dark mode' })
  await expect(toggle).toHaveAttribute('aria-pressed', 'true')
  expect(charts).toEqual([])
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

test('the login panel keeps its English and Chinese caption on a single line', async ({ page }) => {
  await page.setViewportSize({ width: 1024, height: 600 })
  await page.route('**/api/auth/providers', route => route.fulfill({ json: { microsoft: false } }))
  await page.goto('/login')
  const caption = page.locator('.hero-copy')
  async function expectSingleLine(title: string) {
    await expect(caption).toHaveText(title)
    await expect(caption).toBeVisible()
    await page.evaluate(() => document.fonts.ready)
    expect(await caption.evaluate(el =>
      el.scrollWidth <= el.clientWidth && el.clientHeight <= Math.ceil(parseFloat(getComputedStyle(el).lineHeight))
    )).toBe(true)
  }
  await expectSingleLine('IT support, all in one place.')
  await page.getByRole('button', { name: '中文' }).click()
  await page.getByRole('button', { name: 'Toggle dark mode' }).click()
  await expectSingleLine('IT 支持，一站搞定。')
  await page.setViewportSize({ width: 1023, height: 768 })
  await expect(caption).toBeHidden()
})

test('the factory scene loads only on desktop and follows live motion preferences', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 })
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await page.route('**/api/auth/providers', route => route.fulfill({ json: { microsoft: false } }))
  const factory = /\/solar-factory[^/]*\.svg$/
  const requests: string[] = []
  page.on('request', request => {
    if (factory.test(request.url())) requests.push(request.url())
  })
  await page.goto('/login')
  await expect(page.locator('#email')).toBeVisible()
  const stage = page.locator('.hero-stage')
  await expect(stage).toBeHidden()
  expect(requests).toHaveLength(0)

  const loaded = page.waitForResponse(factory)
  await page.setViewportSize({ width: 1024, height: 600 })
  const asset = await loaded
  expect(asset.ok()).toBe(true)
  expect(asset.headers()['content-type']).toMatch(/^image\/svg\+xml\b/)
  await expect(stage).toBeVisible()
  const still = `url("${asset.url()}")`
  await expect(stage).toHaveCSS('background-image', still)
  await page.emulateMedia({ reducedMotion: 'no-preference' })
  await expect(stage).toHaveCSS('background-image', `url("${asset.url()}#animate")`)
  await page.emulateMedia({ reducedMotion: 'reduce' })
  await expect(stage).toHaveCSS('background-image', still)
  // Chromium can request the SVG again when the fragment changes. Both modes must use the same file.
  expect([...new Set(requests)]).toEqual([asset.url()])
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
  const label = page.locator('.apexcharts-datalabels text').first()
  const open = page.locator('.status-ring circle').first()
  const toggle = page.getByRole('button', { name: 'Toggle dark mode' })
  await expect(open).toHaveCSS('stroke', 'rgb(255, 161, 152)')
  await expect(label).toHaveCSS('fill', secondary)
  await toggle.click()
  await expect(open).toHaveCSS('stroke', 'rgb(185, 28, 28)')
  await expect(label).toHaveCSS('fill', 'rgb(87, 83, 78)')
  await toggle.click()
  await expect(label).toHaveCSS('fill', secondary)
  await page.setViewportSize({ width: 320, height: 740 })
  await expect(page.locator('.apexcharts-xaxis-texts-g')).toContainText('Low')
  const compliance = page.getByText('95%', { exact: true })
  await expect(compliance).toBeVisible()
  expect(await compliance.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true)
})

test('the ticket status ring exposes counts, shares and keyboard links to filtered lists', async ({ page }) => {
  await mockAdmin(page, {
    '/api/dashboard/stats': { status_counts: { open: 2, in_progress: 1, pending: 1, resolved: 3, closed: 3 } },
    '/api/tickets': { current_page: 1, last_page: 1, total: 0, data: [] },
  })
  await page.goto('/')
  const ring = page.locator('.status-ring')
  const legend = page.getByRole('navigation', { name: 'Tickets by Status' })
  const progress = legend.getByRole('link', { name: /In Progress/ })
  await expect(legend.getByRole('link')).toHaveCount(5)
  await expect(ring.locator('circle')).toHaveCount(5)
  await expect(ring.locator('strong')).toHaveText('10')
  await expect(progress).toContainText('10%')
  await legend.getByRole('link', { name: /Resolved/ }).hover()
  await expect(ring.locator('strong')).toHaveText('3')
  await expect(ring).toContainText('Resolved')
  await page.mouse.move(0, 0)
  await expect(ring).toContainText('Total tickets')
  await progress.focus()
  await expect(ring).toContainText('In Progress')
  await progress.press('Enter')
  await expect(page).toHaveURL(/\/tickets\?status=in_progress$/)
  await expect(page.locator('main select').first()).toHaveValue('in_progress')
})

test('the status ring handles empty, single and very small shares on a Chinese phone layout', async ({ page }) => {
  await page.setViewportSize({ width: 375, height: 812 })
  await page.addInitScript(() => localStorage.setItem('locale', 'zh'))
  const stats: { status_counts: Record<string, number> | [] } = { status_counts: [] }
  await mockAdmin(page, { '/api/dashboard/stats': stats })
  await page.goto('/')
  const ring = page.locator('.status-ring')
  const legend = page.getByRole('navigation', { name: '按状态统计' })
  await expect(ring.locator('strong')).toHaveText('0')
  await expect(legend.getByText('—', { exact: true })).toHaveCount(5)
  stats.status_counts = { resolved: 4 }
  await page.reload()
  await expect(ring.locator('strong')).toHaveText('4')
  await expect(ring.locator('circle')).toHaveCount(1)
  await expect(ring.locator('circle')).not.toHaveAttribute('stroke-dasharray')
  await expect(legend.getByRole('link', { name: /已解决/ })).toContainText('100%')
  stats.status_counts = { resolved: 10000, open: 1 }
  await page.reload()
  await expect(ring.locator('strong')).toHaveText('10,001')
  await expect(legend.getByRole('link', { name: /待处理/ })).toContainText('<0.1%')
  await expect(legend.getByRole('link', { name: /已解决/ })).toContainText('>99.9%')
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(375)
})

test('dense trends leave space between dates and long department names remain readable', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 740 })
  const department = 'Operations and Facilities Management'
  const trends = Array.from({ length: 90 }, (_, i) => ({
    date: new Date(Date.UTC(2026, 0, i + 1)).toISOString().slice(0, 10),
    created: i % 5, resolved: i % 3,
  }))
  await mockAdmin(page, {
    '/api/dashboard/stats': {
      trends, status_counts: { open: 2 },
      department_counts: [
        { department: { id: 1, name: 'Finance' }, count: 2 },
        { department: { id: 2, name: department }, count: 5 },
      ],
    },
  })
  await page.goto('/')
  const first = page.locator('.department-bars li').first()
  await expect(first).toContainText(department)
  expect(await first.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true)
  const labels = page.locator('.apexcharts-xaxis-texts-g text')
  await expect.poll(() => labels.evaluateAll(nodes => {
    const dates = nodes.filter(n => n.textContent?.trim()).map(n => n.getBoundingClientRect())
    return dates.length >= 2 && dates.every((box, i) => !i || box.left > dates[i - 1].right)
  })).toBe(true)
})
