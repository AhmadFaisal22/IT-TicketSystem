import { expect, test, type Page } from '@playwright/test'

// Exercise the built Vue app, router, Pinia store and real Axios interceptors.
// Intercept the API so this suite never sends email or touches a live account.
const email = 'operator+test@example.test'
const password = 'BrowserTest#579'
const csrf = 'browser-csrf'
const user = { id: 7, role: 'user', name: 'Operator', email, department_id: 1, locale: 'en' }

async function mockApi(page: Page) {
  const writes: Array<{ path: string, csrf: string, body: unknown }> = []
  await page.route('**/api/**', async route => {
    const request = route.request()
    const path = new URL(request.url()).pathname
    if (path === '/api/auth/csrf-cookie') {
      return route.fulfill({ status: 204, headers: { 'Set-Cookie': `XSRF-TOKEN=${csrf}; Path=/; SameSite=Lax` } })
    }
    if (request.method() === 'POST') {
      writes.push({ path, csrf: request.headers()['x-xsrf-token'], body: request.postDataJSON() })
      return route.fulfill({ json: { message: 'OK' } })
    }
    const responses: Record<string, unknown> = {
      '/api/auth/me': user,
      '/api/auth/providers': { microsoft: false },
      '/api/notifications/unread-count': { count: 0 },
      '/api/departments': [{ id: 1, name: 'Sales' }, { id: 2, name: 'IT' }],
      '/api/users/it-staff': [{ id: 10, name: 'Agent' }],
      '/api/tickets': { data: [], current_page: 1, last_page: 1, total: 0 },
    }
    return route.fulfill({ json: responses[path] ?? [] })
  })
  return writes
}

for (const form of ['verify-email', 'reset-password', 'forgot-password']) {
  test(`first ${form} submission in a fresh browser`, async ({ page }) => {
    const writes = await mockApi(page)
    const isForgot = form === 'forgot-password'
    const link = isForgot ? '' : '#token=test-link&email=' + encodeURIComponent(email)
    await page.goto('/' + form + link)
    await expect(page).toHaveURL('/' + form)
    if (isForgot) {
      await page.locator('input[type=email]').fill(email)
    } else {
      for (const field of await page.locator('input[type=password]').all()) await field.fill(password)
    }
    await page.locator('button[type=submit]').click()
    await expect.poll(() => writes.length).toBe(1)
    expect(writes[0]).toMatchObject({
      path: '/api/auth/' + form, csrf,
      body: isForgot ? { email } : { token: 'test-link', email, password, password_confirmation: password },
    })
  })
}

test('links issued before the change still work and leave no query in history', async ({ page }) => {
  const writes = await mockApi(page)
  await page.goto('/verify-email?token=old&email=' + encodeURIComponent(email))
  await expect(page).toHaveURL('/verify-email')
  await page.locator('#password').fill(password)
  await page.locator('#password_confirmation').fill(password)
  await page.locator('button[type=submit]').click()
  await expect.poll(() => writes[0]?.body).toMatchObject({ token: 'old', email })
})

test('Microsoft callback clears the URL before sending a matching code by POST', async ({ page }) => {
  await mockApi(page)
  const state = 'a'.repeat(48)
  await page.addInitScript(value => sessionStorage.setItem('ssoState', value), state)
  let callbackPage: string | undefined
  await page.route('**/api/auth/callback/microsoft*', async route => {
    callbackPage = page.url()
    await route.fulfill({ json: { user } })
  })
  const pending = page.waitForRequest('**/api/auth/callback/microsoft*')
  await page.goto('/auth/callback?code=example-code&state=' + state)
  const request = await pending
  expect(request.method()).toBe('POST')
  expect(new URL(request.url()).search).toBe('')
  expect(request.postDataJSON()).toEqual({ code: 'example-code', state })
  expect(request.headers()['x-xsrf-token']).toBe(csrf)
  await expect(page).toHaveURL('/tickets')
  expect(callbackPage).toBe(new URL('/auth/callback', page.url()).href)
  expect(await page.evaluate(() => sessionStorage.getItem('ssoState'))).toBeNull()
})

test('Microsoft callback rejects a mismatched state without exchanging the code', async ({ page }) => {
  const writes = await mockApi(page)
  await page.addInitScript(() => sessionStorage.setItem('ssoState', 'a'.repeat(48)))
  await page.goto('/auth/callback?code=example-code&state=' + 'b'.repeat(48))
  await expect(page).toHaveURL('/login')
  await expect(page.getByText(/Microsoft sign-in could not be completed/i)).toBeVisible()
  expect(writes).toEqual([])
  expect(await page.evaluate(() => sessionStorage.getItem('ssoState'))).toBeNull()
})

async function signedInPage(page: Page, department: number | null = 1) {
  await mockApi(page)
  await page.route('**/api/auth/me', route => route.fulfill({ json: { ...user, department_id: department } }))
  await page.context().addCookies([{ name: 'it_helpdesk_session', value: 'opaque-browser-session',
    url: 'http://127.0.0.1:4173', httpOnly: true, sameSite: 'Lax' }])
  await page.goto('/tickets/create')
  await expect(page.getByRole('button', { name: 'Logout' })).toBeVisible()
}

test('requesters reach their tickets without starting IT dashboard requests', async ({ page }) => {
  const dashboards: string[] = []
  page.on('request', request => {
    if (request.url().includes('/api/dashboard/')) dashboards.push(request.url())
  })
  await signedInPage(page)
  await expect(page.locator('select').filter({ hasText: 'Sales' })).toBeDisabled()
  await page.goto('/')
  await expect(page).toHaveURL('/tickets')
  await page.goto('/admin/sla')
  await expect(page).toHaveURL('/tickets')
  expect(dashboards).toEqual([])
})

test('first ticket saves a missing department once before submitting the ticket', async ({ page }) => {
  await signedInPage(page, null)
  const events: string[] = []
  await page.route('**/api/auth/department', async route => {
    const request = route.request()
    events.push(request.method() + ' department ' + request.postDataJSON().department_id)
    await route.fulfill({ json: { ...user, department_id: 2 } })
  })
  await page.route('**/api/tickets', async route => {
    if (route.request().method() !== 'POST') return route.fallback()
    events.push('POST ticket')
    await route.fulfill({ status: 201, json: { id: 123 } })
  })
  await expect(page.getByText(/saved to your profile/i)).toBeVisible()
  await page.locator('form input[required]').fill('Printer')
  await page.locator('form textarea').fill('Out of paper')
  await page.locator('select').filter({ hasText: 'Sales' }).selectOption('2')
  await page.locator('select').filter({ hasText: 'Agent' }).selectOption('10')
  await page.locator('button[type=submit]').click()
  await expect(page).toHaveURL('/tickets')
  expect(events).toEqual(['PATCH department 2', 'POST ticket'])
})

test('requesters cannot submit tickets under a disabled department', async ({ page }) => {
  await signedInPage(page, 99)
  await expect(page.getByText(/department is inactive/i)).toBeVisible()
  await expect(page.locator('button[type=submit]')).toBeDisabled()
})

test('separate file selections have one combined limit and keep the accepted files', async ({ page }) => {
  await signedInPage(page)
  const input = page.locator('input[type=file][multiple]')
  const choose = (name: string, bytes: number) => input.evaluate((element: HTMLInputElement, file) => {
    const transfer = new DataTransfer()
    transfer.items.add(new File([new Uint8Array(file.bytes)], file.name, { type: 'application/pdf' }))
    element.files = transfer.files
    element.dispatchEvent(new Event('change'))
  }, { name, bytes })
  await choose('first.pdf', 10 * 1024 * 1024)
  await choose('second.pdf', 10 * 1024 * 1024)
  await choose('over.pdf', 1)
  await expect(page.getByText(/20 MiB total/)).toHaveCount(2)
  await expect(page.getByText('first.pdf')).toBeVisible()
  await expect(page.getByText('second.pdf')).toBeVisible()
  await expect(page.getByText('over.pdf')).toHaveCount(0)
})

test('logout uses the unreadable session cookie and waits for the server', async ({ page }) => {
  await signedInPage(page)
  const pending = page.waitForRequest('**/api/auth/logout')
  let resume!: () => void
  const released = new Promise<void>(resolve => { resume = resolve })
  await page.route('**/api/auth/logout', async route => {
    await released
    await route.fulfill({ json: { message: 'Logged out' } })
  })
  await page.getByRole('button', { name: 'Logout' }).click()
  const request = await pending
  expect(request.headers().authorization).toBeUndefined()
  expect(await request.headerValue('cookie')).toContain('it_helpdesk_session=opaque-browser-session')
  expect(request.headers()['x-xsrf-token']).toBe(csrf)
  expect(await page.evaluate(() => document.cookie)).not.toContain('opaque-browser-session')
  await expect(page).toHaveURL('/tickets/create')
  resume()
  await expect(page).toHaveURL('/login')
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
})

test('offline logout blocks automatic restoration and offers a retry', async ({ page }) => {
  await signedInPage(page)
  await page.route('**/api/auth/logout', route => route.abort('failed'))
  await page.getByRole('button', { name: 'Logout' }).click()
  await expect(page.getByText(/could not confirm that the server/i)).toBeVisible()
  await page.goto('/tickets')
  await expect(page).toHaveURL('/login')
  await page.unroute('**/api/auth/logout')
  await page.getByRole('button', { name: 'Retry sign-out' }).click()
  await expect(page.getByText(/could not confirm that the server/i)).toHaveCount(0)
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
})

test('logging out removes protected screens from a second open tab', async ({ page, context }) => {
  await signedInPage(page)
  const second = await context.newPage()
  await mockApi(second)
  await second.goto('/tickets')
  await expect(second.getByRole('button', { name: 'Logout' })).toBeVisible()
  await page.getByRole('button', { name: 'Logout' }).click()
  await expect(page).toHaveURL('/login')
  await expect(second).toHaveURL('/login')
  await expect(second.getByRole('button', { name: 'Logout' })).toHaveCount(0)
})

test('logout accepts an already expired session without an offline warning', async ({ page }) => {
  await signedInPage(page)
  await page.route('**/api/auth/logout', route => route.fulfill({ status: 401, json: {} }))
  await page.getByRole('button', { name: 'Logout' }).click()
  await expect(page).toHaveURL('/login')
  await expect(page.locator('input[type=email]')).toBeVisible()
  await expect(page.getByText(/could not confirm that the server/i)).toHaveCount(0)
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
})

async function fillSignIn(page: Page) {
  await page.goto('/login')
  await page.locator('#email').fill(email)
  await page.locator('#password').fill(password)
  return page.locator('button[type=submit]')
}

test('login 419 never replays the password and the next click refreshes CSRF', async ({ page, context, baseURL }) => {
  await mockApi(page)
  await context.addCookies([{ name: 'XSRF-TOKEN', value: 'stale', url: baseURL! }])
  const tokens: string[] = []
  await page.route('**/api/auth/login', route => {
    tokens.push(route.request().headers()['x-xsrf-token'])
    return route.fulfill({ status: tokens.length === 1 ? 419 : 401, json: { message: '' } })
  })
  const submit = await fillSignIn(page)
  await submit.click()
  await expect(page.getByRole('alert')).toContainText('419')
  await expect(page.getByText('Login attempts')).toHaveCount(0)
  expect(tokens).toEqual(['stale'])
  await submit.click()
  await expect(page.getByRole('alert')).toContainText('Incorrect email or password')
  await expect(page.getByRole('alert')).toContainText('4 / 5')
  expect(tokens).toEqual(['stale', csrf])
})

test('a missing CSRF cookie stops the login before sending any credentials', async ({ page }) => {
  const writes = await mockApi(page)
  await page.route('**/api/auth/csrf-cookie', route => route.fulfill({ status: 204 }))
  const submit = await fillSignIn(page)
  await submit.click()
  await expect(page.getByRole('alert')).toContainText('cookies')
  await expect(submit).toBeEnabled()
  expect(writes).toEqual([])
})

test('login times out across CSRF and POST without counting a bad password', async ({ page }) => {
  await page.clock.install()
  await mockApi(page)
  let loginCalls = 0
  let finishCsrf!: () => void
  const delayedCsrf = new Promise<void>(resolve => { finishCsrf = resolve })
  await page.route('**/api/auth/csrf-cookie', async route => {
    await delayedCsrf
    await route.fallback()
  })
  await page.route('**/api/auth/login', () => { loginCalls++ })
  const submit = await fillSignIn(page)
  const csrfRequest = page.waitForRequest('**/api/auth/csrf-cookie')
  await submit.click()
  await csrfRequest
  await page.clock.fastForward(8000)
  finishCsrf()
  await expect.poll(() => loginCalls).toBe(1)
  await expect(submit).toBeDisabled()
  await page.clock.fastForward(7100)
  await expect(page.getByRole('alert')).toContainText('timed out')
  await expect(submit).toBeEnabled()
  await expect(page.getByText('Login attempts')).toHaveCount(0)
  expect(loginCalls).toBe(1)
})

test('network failures are distinct from password failures in Chinese', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/auth/login', route => route.abort('failed'))
  const submit = await fillSignIn(page)
  await page.getByRole('button', { name: '中文' }).click()
  await submit.click()
  await expect(page.getByRole('alert')).toContainText('请检查网络')
  await expect(page.getByText('登录尝试')).toHaveCount(0)
  await expect(submit).toBeEnabled()
})

test('a network filter block does not imply an account has been disabled', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/auth/login', route => route.fulfill({
    status: 403, contentType: 'text/html', body: '<p>Web page blocked</p>',
  }))
  const submit = await fillSignIn(page)
  await submit.click()
  await expect(page.getByRole('alert')).toContainText('Sign-in was blocked')
  await expect(page.getByText('Login attempts')).toHaveCount(0)
})

test('insecure remote HTTP pages do not offer password entry', async ({ page, baseURL }) => {
  await mockApi(page)
  // Serve the same local build at a simulated non-loopback HTTP origin.
  await page.route('http://helpdesk.test:8088/**', async route => {
    const path = new URL(route.request().url()).pathname
    if (path.startsWith('/api/')) return route.fallback()
    return route.fulfill({ response: await page.request.get(new URL(path, baseURL).href) })
  })
  for (const path of ['login', 'verify-email', 'reset-password']) {
    await page.goto('http://helpdesk.test:8088/' + path + '#token=test-link&email=' + encodeURIComponent(email))
    await expect(page.getByRole('alert')).toContainText('HTTPS')
    await expect(page.locator('input[type=password]')).toHaveCount(0)
  }
  // A font or image request may still be using page.request at teardown.
  await page.unrouteAll({ behavior: 'wait' })
})

test('password sign-in clears legacy tokens and restores the session from the server', async ({ page }) => {
  await mockApi(page)
  await page.addInitScript(() => localStorage.setItem('token', 'legacy-browser-token'))
  const authHeaders: string[] = []
  page.on('request', request => {
    if (request.headers().authorization) authHeaders.push(request.headers().authorization)
  })
  await page.route('**/api/auth/login', route => route.fulfill({ json: { user } }))
  await page.goto('/login')
  await page.locator('#email').fill(email)
  await page.locator('input[type=password]').fill(password)
  await page.locator('button[type=submit]').click()
  await expect(page).toHaveURL('/tickets')
  const check = page.waitForRequest('**/api/auth/me')
  await page.reload()
  await check
  await expect(page.getByRole('button', { name: 'Logout' })).toBeVisible()
  expect(authHeaders).toEqual([])
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
})

test('an expired session returns a protected page to sign-in', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/auth/me', route => route.fulfill({ status: 401, json: {} }))
  await page.goto('/tickets')
  await expect(page).toHaveURL('/login')
  await expect(page.locator('#email')).toBeVisible()
})

test('an unattended page clears protected data at the server idle deadline', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/auth/me', route => route.fulfill({
    headers: { 'X-Session-Idle-Seconds': '2' }, json: user,
  }))
  await page.goto('/tickets')
  await expect(page.getByRole('button', { name: 'Logout' })).toBeVisible()
  await expect(page).toHaveURL('/login')
  await expect(page.locator('#email')).toBeVisible()
})

test('a stale CSRF cookie refreshes once before a rejected write is retried', async ({ page }) => {
  await mockApi(page)
  await page.context().addCookies([{ name: 'XSRF-TOKEN', value: 'stale', url: 'http://127.0.0.1:4173' }])
  const headers: string[] = []
  await page.route('**/api/auth/forgot-password', async route => {
    headers.push(route.request().headers()['x-xsrf-token'])
    await route.fulfill({ status: headers.length === 1 ? 419 : 200, json: {} })
  })
  await page.goto('/forgot-password')
  await page.locator('input[type=email]').fill(email)
  await page.locator('button[type=submit]').click()
  await expect(page.getByText('Check your email')).toBeVisible()
  expect(headers).toEqual(['stale', csrf])
})

test('security log is admin-only, supports filtering and exports matching results', async ({ page }) => {
  await mockApi(page)
  await page.route('**/api/auth/me', route => route.fulfill({ json: { ...user, role: 'admin' } }))
  const event = { id: 9, actor_name: 'Taylor', actor_id: 5, action: 'login', result: 'success',
    ip_address: '192.0.2.10', created_at: '2026-05-10T12:00:00Z' }
  await page.route('**/api/admin/security-logs*', route => route.fulfill({ json: {
    data: [event], current_page: 1, last_page: 1, from: 1, total: 1, counts: { success: 1 },
    actions: { login: { en: 'Password sign-in', zh: '密码登录' } },
    results: { success: { en: 'Success', zh: '成功' } }, retention_days: 90, export_limit: 5000,
  } }))
  await page.route('**/api/admin/security-logs/export*', route => route.fulfill({
    contentType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', body: 'mock export',
  }))
  await page.goto('/admin/security-logs')
  await expect(page.getByRole('heading', { name: 'Security log' })).toBeVisible()
  await expect(page.getByRole('cell', { name: 'Password sign-in' })).toBeVisible()
  await page.getByPlaceholder('Name or user ID').fill('Taylor')
  await page.getByPlaceholder('IPv4 or IPv6').fill('192.0.2.10')
  await page.locator('main select').selectOption('login')
  await page.locator('input[type=date]').first().fill('2026-05-10')
  await page.locator('input[type=date]').last().fill('2026-05-10')
  const list = page.waitForRequest('**/api/admin/security-logs?user=Taylor*')
  await page.getByRole('button', { name: 'Apply filters' }).click()
  const filtered = new URL((await list).url()).searchParams
  expect(filtered.get('ip')).toBe('192.0.2.10')
  expect(filtered.get('action')).toBe('login')
  expect(Date.parse(filtered.get('until')!)).toBeGreaterThan(Date.parse(filtered.get('from')!))
  const download = page.waitForRequest('**/api/admin/security-logs/export*')
  await page.getByRole('button', { name: 'Export Excel' }).click()
  const exported = new URL((await download).url()).searchParams
  for (const key of ['user', 'ip', 'action', 'from', 'until']) expect(exported.get(key)).toBe(filtered.get(key))
  await page.getByRole('button', { name: '中文' }).click()
  await expect(page.getByRole('heading', { name: '安全日志' })).toBeVisible()
  await page.setViewportSize({ width: 375, height: 812 })
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(375)
  await expect(page.getByText('密码登录', { exact: true }).last()).toBeVisible()
})

for (const role of ['user', 'it_staff']) {
  test(role + ' cannot open the security log', async ({ page }) => {
    await mockApi(page)
    await page.route('**/api/auth/me', route => route.fulfill({ json: { ...user, role } }))
    const logs: string[] = []
    page.on('request', r => { if (r.url().includes('/api/admin/security-logs')) logs.push(r.url()) })
    await page.goto('/admin/security-logs')
    await expect(page).toHaveURL(role === 'user' ? '/tickets' : '/')
    await expect(page.getByRole('link', { name: 'Security log' })).toHaveCount(0)
    expect(logs).toEqual([])
  })
}
