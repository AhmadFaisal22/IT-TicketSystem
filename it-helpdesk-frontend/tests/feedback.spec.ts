import { expect, test, type Page, type Route } from '@playwright/test'

const staff = [{ id: 7, name: 'Sam' }, { id: 8, name: 'Alex' }]
const ticket = {
  id: 12, ticket_number: 'TKT-00012', title: 'Laptop setup', description: 'Set up a new laptop',
  priority: 'medium', status: 'open', assigned_to: 7, assignee: staff[0], created_at: '2026-10-03',
}
const asset = {
  id: 12, asset_tag: 'IT-012', category: 'Laptop', status: 'assigned', assigned_to: 7, assignee: staff[0],
  attachments: [{ id: 4, original_name: 'receipt.pdf', mime_type: 'application/pdf' }],
}
const list = (item: object) => ({ current_page: 1, last_page: 1, total: 1, data: [item] })
const option = { id: 5, name: 'Operations', name_zh: '运营', status: 'active' }
const fixtures: Record<string, unknown> = {
  '/auth/me': { id: 3, name: 'Operator', role: 'admin', locale: 'en' },
  '/auth/providers': { microsoft: false },
  '/notifications/unread-count': { count: 0 },
  '/tickets': list(ticket), '/tickets/12': ticket, '/tickets/12/comments': [],
  '/assets': list(asset), '/assets/12': asset,
  '/users/it-staff': staff, '/users/assignable': staff, '/users': list({ ...staff[0], active: true, role: 'user' }),
  '/departments': [option], '/asset-locations': [option], '/asset-categories': [option], '/asset-manufacturers': [option],
  '/sla-policies': [{ id: 5, priority: 'high', response_hours: 2, resolution_hours: 8 }],
  '/resources': [{ key: 'onboarding_template', original_name: 'onboarding.xlsx', size: 128, updated_at: '2026-10-03' }],
}
const unavailable = (route: Route) => route.fulfill({ status: 503, json: { message: 'INTERNAL DIAGNOSTIC' } })
const proxyPage = (route: Route) => route.fulfill({ status: 200, contentType: 'text/html', body: '<h1>BLOCK PAGE</h1>' })
const dismiss = (page: Page) => page.getByRole('button', { name: 'Dismiss notification' })

test.beforeEach(async ({ page }) => {
  await page.route('**/api/**', route => {
    const path = new URL(route.request().url()).pathname.slice(4)
    if (path === '/auth/csrf-cookie') {
      return route.fulfill({ status: 204, headers: { 'Set-Cookie': 'XSRF-TOKEN=test; Path=/' } })
    }
    return route.fulfill({ json: fixtures[path] ?? [] })
  })
})

test.afterEach(async ({ page }) => {
  expect(await page.pageErrors()).toEqual([])
})

for (const [kind, message, empty, item] of [
  ['tickets', 'Couldn’t load tickets', 'No tickets found', 'TKT-00012'],
  ['assets', 'Couldn’t load assets', 'No assets found', 'IT-012'],
]) {
  test(`${kind} errors replace empty states and retry preserves the query`, async ({ page }) => {
    const urls: string[] = []
    await page.route(`**/api/${kind}?*`, route => {
      urls.push(route.request().url())
      return urls.length === 1 ? unavailable(route) : route.fallback()
    })
    await page.goto(`/${kind}?search=lab&page=2`)
    await expect(page.getByRole('alert')).toContainText(message)
    await expect(page.getByRole('alert')).toContainText('server encountered an error')
    await expect(page.getByText(empty)).toHaveCount(0)
    await expect(page.getByText('INTERNAL DIAGNOSTIC')).toHaveCount(0)
    await expect(dismiss(page)).toHaveCount(0)
    await page.getByRole('button', { name: 'Retry' }).click()
    await expect(page.getByRole('cell', { name: item })).toBeVisible()
    expect(urls).toHaveLength(2)
    expect(urls[1]).toBe(urls[0])
    expect(new URL(urls[1]).searchParams.get('page')).toBe('2')
    expect(new URL(urls[1]).searchParams.get('search')).toBe('lab')
    await expect(page.getByRole('alert')).toHaveCount(0)
  })
}

test('a failed list and failed filters share one retry, then a genuinely empty list is shown', async ({ page }) => {
  await page.route('**/api/departments', unavailable, { times: 1 })
  await page.route('**/api/tickets?*', route => route.fulfill({
    json: { current_page: 1, last_page: 1, total: 0, data: [] },
  }))
  await page.route('**/api/tickets?*', unavailable, { times: 1 })
  await page.goto('/tickets')
  const department = page.locator('select').filter({ hasText: 'Department' })
  await expect(department).toBeDisabled()
  await expect(page.getByRole('alert')).toContainText('Couldn’t load tickets')
  await expect(dismiss(page)).toHaveCount(0)
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.getByText('No tickets found')).toBeVisible()
  await expect(department).toBeEnabled()
  await expect(department).toContainText('Operations')
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('retrying asset filters keeps the displayed rows and does not repeat the list request', async ({ page }) => {
  let reads = 0
  await page.route('**/api/assets?*', route => { reads++; return route.fallback() })
  await page.route('**/api/asset-locations', unavailable, { times: 1 })
  await page.goto('/assets')
  const row = page.getByRole('cell', { name: asset.asset_tag })
  await expect(row).toBeVisible()
  await expect(page.getByRole('alert')).toContainText('Couldn’t load filter options')
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.locator('select').filter({ hasText: 'Location' })).toContainText('Operations')
  await expect(page.getByRole('alert')).toHaveCount(0)
  await expect(row).toBeVisible()
  expect(reads).toBe(1)
})

for (const path of ['/tickets/12', '/tickets/12/edit', '/assets/12', '/assets/12/edit']) {
  test(`${path} recovers from a network error without showing an empty form`, async ({ page }) => {
    await page.route('**/api' + path.replace('/edit', ''), route => route.abort('failed'), { times: 1 })
    await page.goto(path)
    await expect(page.getByRole('alert')).toContainText('Check your connection')
    await expect(page.getByText('Loading...')).toHaveCount(0)
    await expect(page.getByRole('button', { name: 'Save', exact: true })).toHaveCount(0)
    await page.getByRole('button', { name: 'Retry' }).click()
    if (path.includes('/edit')) {
      await expect(page.locator('main input').first()).toHaveValue(path.startsWith('/assets') ? asset.asset_tag : ticket.title)
    } else {
      await expect(page.locator('main')).toContainText(path.startsWith('/assets') ? asset.asset_tag : ticket.title)
    }
    await expect(page.getByRole('alert')).toHaveCount(0)
  })
}

test('a missing ticket has its own back link, while missing comments can be retried separately', async ({ page }) => {
  await page.route('**/api/tickets/12', route => route.fulfill({ status: 404, json: {} }), { times: 1 })
  await page.goto('/tickets/12')
  await expect(page.getByText(/This ticket no longer exists/)).toBeVisible()
  await expect(page.getByRole('link', { name: 'Back to Tickets' })).toBeVisible()
  await page.route('**/api/tickets/12/comments', unavailable, { times: 1 })
  await page.reload()
  await expect(page.getByText(ticket.title)).toBeVisible()
  await expect(page.getByRole('alert')).toContainText('Couldn’t load comments')
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('a failed transfer keeps the owner and reason until the operator retries or cancels', async ({ page }) => {
  await page.route('**/api/tickets/12/assign', unavailable)
  await page.goto('/tickets/12')
  const assignee = page.getByLabel('Assignee', { exact: true })
  const dialog = page.getByRole('dialog')
  const reason = dialog.getByRole('textbox')
  const confirm = dialog.getByRole('button', { name: 'Confirm reassignment' })
  await expect(assignee).toHaveValue('7')
  await assignee.selectOption('8')
  await reason.fill('Switch needs attention')
  await confirm.click()
  await expect(dialog.getByRole('alert')).toContainText('Couldn’t confirm the assignment')
  await expect(reason).toHaveValue('Switch needs attention')
  await expect(assignee).toHaveValue('7')
  await expect(dismiss(page)).toHaveCount(0)
  await page.route('**/api/tickets/12/assign', route => route.fulfill({
    json: { ...ticket, assigned_to: 8, assignee: staff[1] },
  }), { times: 1 })
  await confirm.click()
  await expect(dialog).not.toBeVisible()
  await expect(assignee).toHaveValue('8')
  await assignee.selectOption({ label: 'Unassigned' })
  await expect(reason).toHaveValue('')
  await dialog.getByRole('button', { name: 'Confirm removal' }).click()
  await expect(dialog.getByRole('alert')).toHaveCount(1)
  await dialog.getByRole('button', { name: 'Cancel' }).click()
  await expect(dialog).not.toBeVisible()
  await expect(assignee).toHaveValue('8')
})

test('a delayed close event cannot clear the next assignment or carry over its private reason', async ({ page }) => {
  await page.goto('/tickets/12')
  await page.getByLabel('Assignee', { exact: true }).selectOption('8')
  const dialog = page.getByRole('dialog')
  await dialog.getByRole('textbox').fill('Only for Alex')
  // Reopen in the same browser task so the previous native close event is still queued.
  await dialog.evaluate(async element => {
    const closed = new Promise<void>(resolve => element.addEventListener('close', () => resolve(), { once: true }))
    const select = document.querySelector<HTMLSelectElement>('#ticket-assignee')!
    element.querySelector<HTMLButtonElement>('button[type=button]')!.click()
    select.value = ''
    select.dispatchEvent(new Event('change', { bubbles: true }))
    await closed
  })
  await expect(dialog.getByRole('button', { name: 'Confirm removal' })).toBeVisible()
  await expect(dialog.getByRole('textbox')).toHaveValue('')
})

test('a reassignment conflict cannot overwrite a colleague’s change', async ({ page }) => {
  await page.route('**/api/tickets/12/assign', route => route.fulfill({ status: 409, json: {} }))
  await page.goto('/tickets/12')
  await page.getByLabel('Assignee', { exact: true }).selectOption('8')
  const confirm = page.getByRole('button', { name: 'Confirm reassignment' })
  const request = page.waitForRequest('**/api/tickets/12/assign')
  await confirm.click()
  expect((await request).postDataJSON()).toEqual({ assigned_to: 8, expected_assigned_to: 7, reason: null })
  await expect(page.getByRole('alert')).toContainText('Refresh the page')
  await expect(confirm).toBeDisabled()
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).not.toBeVisible()
})

test('cancelling discards the reason and removal requires confirmation on a narrow Chinese screen', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 740 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.addInitScript(() => localStorage.setItem('locale', 'zh'))
  const writes: unknown[] = []
  await page.route('**/api/tickets/12/assign', route => {
    writes.push(route.request().postDataJSON())
    return route.fulfill({ json: { ...ticket, assigned_to: null, assignee: null } })
  })
  await page.goto('/tickets/12')
  const assignee = page.getByLabel('负责人', { exact: true })
  await assignee.selectOption('8')
  const dialog = page.getByRole('dialog', { name: '转派工单' })
  await expect(dialog).toContainText('仅 IT 人员和管理员可见')
  await expect(dialog.getByRole('button', { name: '确认转派' })).toBeInViewport()
  await dialog.getByRole('textbox').fill('只用于这次转派')
  await dialog.getByRole('button', { name: '取消' }).click()
  await expect(assignee).toHaveValue('7')
  expect(writes).toHaveLength(0)
  await assignee.selectOption({ label: '未分配' })
  await page.getByRole('button', { name: '确认移除' }).click()
  await expect(assignee).toHaveValue('')
  expect(writes).toEqual([{ assigned_to: null, expected_assigned_to: 7, reason: null }])
  await assignee.selectOption('8')
  await expect(page.getByRole('button', { name: '确认分配' })).toBeVisible()
  await page.keyboard.press('Escape')
  await expect(assignee).toHaveValue('')
  expect(writes).toHaveLength(1)
})

test('a handled comment error keeps the draft, without also showing a toast', async ({ page }) => {
  await page.route('**/api/tickets/12/comments', route => route.request().method() === 'POST'
    ? route.fulfill({ status: 422, json: { message: 'Check comment length' } }) : route.fallback())
  await page.goto('/tickets/12')
  await page.locator('textarea').fill('Draft')
  await page.getByRole('button', { name: 'Send' }).click()
  await expect(page.getByRole('alert')).toHaveText('Check comment length')
  await expect(page.locator('textarea')).toHaveValue('Draft')
  await expect(dismiss(page)).toHaveCount(0)
})

test('a delayed comments response keeps a reply submitted during the read', async ({ page }) => {
  let release!: () => void
  const pending = new Promise<void>(resolve => { release = resolve })
  const reply = { id: 52, user: staff[0], body: 'Confirmed reply', created_at: '2026-10-03' }
  await page.route('**/api/tickets/12/comments', async route => {
    if (route.request().method() === 'POST') return route.fulfill({ json: reply })
    await pending
    return route.fulfill({ json: [{ ...reply, id: 10, body: 'Older reply' }] })
  })
  const started = page.waitForRequest('**/api/tickets/12/comments')
  await page.goto('/tickets/12')
  await started
  await page.locator('textarea').fill(reply.body)
  await page.getByRole('button', { name: 'Send' }).click()
  await expect(page.locator('textarea')).toHaveValue('')
  release()
  await expect(page.getByText('Older reply')).toBeVisible()
  await expect(page.getByText(reply.body)).toBeVisible()
})

async function openTicketBeforePolling(page: Page) {
  await page.goto('/tickets/12')
  // A 31s jump also expires any of the 30s initial reads still in flight.
  const assignee = page.getByLabel('Assignee', { exact: true })
  await expect(assignee).toBeEnabled()
  await expect(assignee).toHaveValue('7')
  await expect(page.getByText('No comments yet.', { exact: false })).toBeVisible()
  return assignee
}

test('automatic unread count and polling failures stay silent, explicit status errors do not', async ({ page }) => {
  await page.clock.install()
  await page.route('**/api/notifications/unread-count', unavailable)
  await page.route('**/api/tickets/12/status', route => route.fulfill({ status: 429, json: {} }))
  await openTicketBeforePolling(page)
  await page.route('**/api/tickets/12', unavailable)
  const poll = page.waitForResponse('**/api/tickets/12')
  await page.clock.fastForward(31_000)
  expect((await poll).request().headers()['x-helpdesk-background']).toBe('1')
  await expect(page.getByRole('alert')).toHaveCount(0)
  const action = page.getByRole('button', { name: 'In Progress' })
  await action.click()
  await expect(page.getByRole('alert')).toContainText('Too many requests')
  await expect(action).toBeEnabled()
  // Wait for the replacement, not just a count of one while the first
  // notice is still visible and the second response is in flight.
  await page.route('**/api/tickets/12/status', unavailable)
  await action.click()
  const alert = page.getByRole('alert')
  await expect(alert).toContainText('server encountered an error')
  await expect(alert).toHaveCount(1)
  await alert.hover()
  await page.clock.fastForward(9000)
  await expect(alert).toBeVisible()
  await page.mouse.move(1, 1)
  await page.clock.fastForward(9000)
  await expect(alert).toHaveCount(0)
})

test('a blocked asset write restores the status and assignee and keeps the attachment', async ({ page }) => {
  await page.route('**/api/assets/12/status', proxyPage)
  await page.route('**/api/assets/12/assign', unavailable)
  await page.route('**/api/assets/12/attachments/4', route => route.fulfill({ status: 403, json: {} }))
  await page.goto('/assets/12')
  const status = page.getByLabel('Change Status')
  await status.selectOption('in_repair')
  await expect(page.getByRole('alert')).toContainText('unexpected response')
  await expect(page.getByText('BLOCK PAGE')).toHaveCount(0)
  await expect(status).toHaveValue('assigned')
  await dismiss(page).click()
  const search = page.getByRole('searchbox')
  await search.click()
  await page.getByRole('button', { name: /Alex/ }).click()
  await page.getByRole('button', { name: 'Assign', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('assignment')
  await expect(search).toHaveValue('Sam')
  await dismiss(page).click()
  await page.getByLabel('Delete', { exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Access denied')
  await expect(page.getByText('receipt.pdf')).toBeVisible()
})

test('Chinese dark mode shows import totals and blocks an HTML export on a narrow screen', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 760 })
  await page.emulateMedia({ colorScheme: 'dark' })
  await page.addInitScript(() => localStorage.setItem('locale', 'zh'))
  const downloads: string[] = []
  const dialogs: string[] = []
  page.on('download', file => downloads.push(file.suggestedFilename()))
  page.on('dialog', dialog => { dialogs.push(dialog.type()); void dialog.dismiss() })
  await page.route('**/api/assets/export*', proxyPage)
  await page.route('**/api/assets/import', route => route.fulfill({ json: { created: 3, rejected: [{}] } }))
  await page.goto('/assets')
  const file = { name: 'sample.csv', mimeType: 'text/csv', buffer: Buffer.from('asset_tag') }
  await page.locator('input[type=file]').setInputFiles(file)
  await expect(page.getByRole('status')).toContainText('成功 3 条，失败 1 条')
  const close = page.getByRole('button', { name: '关闭提示' })
  await close.click()
  await page.route('**/api/assets/import', unavailable)
  await page.locator('input[type=file]').setInputFiles(file)
  await expect(page.getByRole('alert')).toContainText('未能确认导入结果')
  await close.click()
  await page.getByRole('button', { name: '导出' }).click()
  await expect(page.getByRole('alert')).toContainText('导出失败')
  await expect(page.getByRole('alert')).toContainText('服务器返回了异常内容')
  await expect(page.getByRole('alert').locator('..')).toHaveCSS('background-color', 'rgb(34, 48, 68)')
  await expect(close).toBeInViewport()
  expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(true)
  expect(downloads).toEqual([])
  expect(dialogs).toEqual([])
})

test('failed ticket export and resource download both report errors instead of saving a file', async ({ page }) => {
  const downloads: string[] = []
  page.on('download', file => downloads.push(file.suggestedFilename()))
  await page.route('**/api/tickets/export*', unavailable)
  await page.goto('/tickets')
  await page.getByRole('button', { name: 'Export' }).click()
  await expect(page.getByRole('alert')).toContainText('Export failed')
  await page.route('**/api/resources/*/download', unavailable)
  await page.goto('/admin/resources')
  await page.getByRole('button', { name: 'onboarding.xlsx' }).click()
  await expect(page.getByRole('alert')).toContainText('Download failed')
  expect(downloads).toEqual([])
})

for (const [path, endpoint] of [
  ['departments', 'departments/5'], ['inventory/categories', 'asset-categories/5'],
  ['inventory/locations', 'asset-locations/5'], ['inventory/manufacturers', 'asset-manufacturers/5'],
  ['sla', 'sla-policies/5'], ['users', 'users/7'],
]) {
  test(`failed deletion in ${path} keeps the row and shows one notice`, async ({ page }) => {
    await page.route('**/api/' + endpoint, unavailable)
    await page.goto('/admin/' + path)
    page.once('dialog', dialog => dialog.accept())
    await page.getByTitle('Delete', { exact: true }).click()
    await expect(page.getByRole('alert')).toContainText('Couldn’t confirm deletion')
    await expect(page.locator('tbody tr')).toHaveCount(1)
  })
}

test('a failed SLA save leaves the dialog editable and a failed refresh after success retries only the read', async ({ page }) => {
  await page.goto('/admin/sla')
  await page.getByRole('button', { name: 'Add Policy' }).click()
  let saves = 0
  await page.route('**/api/sla-policies', route => {
    if (route.request().method() === 'GET') return unavailable(route)
    return ++saves === 1 ? unavailable(route) : route.fulfill({ json: {} })
  })
  const save = page.getByRole('button', { name: 'Save', exact: true })
  await save.click()
  await expect(page.getByRole('alert')).toContainText('Couldn’t confirm the change')
  await expect(save).toBeEnabled()
  await dismiss(page).click()
  await save.click()
  await expect(save).toHaveCount(0)
  await expect(page.getByRole('alert')).toContainText('Couldn’t load data')
  await page.unroute('**/api/sla-policies')
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.getByRole('cell', { name: '8h' })).toBeVisible()
  expect(saves).toBe(2)
})

test('failed user state change keeps the previous value and 401 still redirects to login', async ({ page }) => {
  await page.route('**/api/users/7/toggle-active', unavailable)
  await page.goto('/admin/users')
  const active = page.getByRole('button', { name: 'Active', exact: true })
  await active.click()
  await expect(page.getByRole('alert')).toContainText('status change')
  await expect(active).toBeEnabled()
  await dismiss(page).click()
  await page.route('**/api/users/7/toggle-active', route => route.fulfill({ status: 401, json: {} }))
  await active.click()
  await expect(page).toHaveURL('/login')
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('the user editor keeps typed values while department choices are retried', async ({ page }) => {
  await page.route('**/api/departments', unavailable, { times: 1 })
  await page.goto('/admin/users')
  await page.getByTitle('Edit User', { exact: true }).click()
  const name = page.locator('form input[type=text]').first()
  await name.fill('New name')
  const save = page.getByRole('button', { name: 'Save', exact: true })
  await expect(save).toBeDisabled()
  await expect(page.getByRole('alert')).toContainText('Couldn’t load form options')
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(save).toBeEnabled()
  await expect(name).toHaveValue('New name')
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('a late error from an old search cannot replace newer results', async ({ page }) => {
  let release!: () => void
  const first = new Promise<void>(resolve => { release = resolve })
  await page.route('**/api/tickets?*', async route => {
    if (new URL(route.request().url()).searchParams.get('search') !== 'old') return route.fallback()
    await first
    await unavailable(route)
  })
  const started = page.waitForRequest('**/api/tickets?*search=old*')
  await page.goto('/tickets?search=old')
  await started
  await page.getByPlaceholder('Search tickets...').fill('new')
  const row = page.getByRole('cell', { name: ticket.ticket_number })
  await expect(row).toBeVisible()
  const response = page.waitForResponse('**/api/tickets?*search=old*')
  release()
  await (await response).finished()
  await expect(row).toBeVisible()
  await expect(page.getByRole('alert')).toHaveCount(0)
})

test('a poll already in flight cannot undo a confirmed assignment', async ({ page }) => {
  await page.clock.install()
  const select = await openTicketBeforePolling(page)
  let release!: () => void
  const pending = new Promise<void>(resolve => { release = resolve })
  await page.route('**/api/tickets/12', async route => {
    await pending
    await route.fulfill({ json: ticket })
  })
  await page.route('**/api/tickets/12/assign', route => route.fulfill({
    json: { ...ticket, assigned_to: 8, assignee: staff[1] },
  }))
  const poll = page.waitForRequest('**/api/tickets/12')
  await page.clock.fastForward(31_000)
  await poll
  await select.selectOption('8')
  await page.getByRole('button', { name: 'Confirm reassignment' }).click()
  await expect(select).toHaveValue('8')
  const comments = page.waitForResponse('**/api/tickets/12/comments')
  release()
  await comments
  await expect(select).toHaveValue('8')
})

test('retrying form options keeps a draft and the employee template download reports a blocked request', async ({ page }) => {
  await page.route('**/api/users/it-staff', unavailable, { times: 1 })
  await page.route('**/api/resources/onboarding_template', route => route.fulfill({ json: {
    key: 'onboarding_template', original_name: 'template.xlsx', size: 128,
  } }))
  await page.route('**/api/resources/onboarding_template', unavailable, { times: 1 })
  await page.route('**/api/resources/onboarding_template/download', route => route.fulfill({ status: 403, json: {} }))
  await page.goto('/tickets/create')
  const title = page.getByPlaceholder('Title', { exact: true })
  await title.fill('New employee')
  await expect(page.getByRole('alert')).toContainText('form options')
  await expect(page.locator('form button[type=submit]')).toBeDisabled()
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.locator('form button[type=submit]')).toBeEnabled()
  await expect(title).toHaveValue('New employee')
  await page.getByPlaceholder(/Search categories/).fill('Onboarding')
  await page.getByRole('button', { name: /Onboarding/ }).click()
  await expect(page.getByRole('alert')).toContainText('file information')
  await page.getByRole('button', { name: 'Retry' }).click()
  await page.getByRole('button', { name: 'template.xlsx' }).click()
  await expect(page.getByRole('alert')).toContainText('Access denied')
  await expect(title).toHaveValue('New employee')
})

test('failed dashboard and notification reads recover without false empty states', async ({ page }) => {
  await page.route('**/api/dashboard/stats*', route => route.fulfill({ json: {
    status_counts: { open: 2 }, priority_counts: { high: 2 },
  } }))
  await page.route('**/api/dashboard/sla*', route => route.fulfill({ json: { overall_compliance: 97 } }))
  await page.route('**/api/dashboard/sla*', unavailable, { times: 1 })
  await page.route('**/api/notifications', route => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/notifications', unavailable, { times: 1 })
  await page.goto('/')
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.getByText('97%')).toBeVisible()
  await page.getByRole('button', { name: 'Notifications', exact: true }).click()
  await expect(page.getByRole('alert')).toContainText('Couldn’t load data')
  await expect(page.getByText('No notifications')).toHaveCount(0)
  await page.getByRole('button', { name: 'Retry' }).click()
  await expect(page.getByText('No notifications')).toBeVisible()
})

test('a recovered 419 on a normal write is silent, a repeated 419 gives just one session error', async ({ page }) => {
  let requests = 0
  await page.route('**/api/users/7/toggle-active', route => ++requests === 2
    ? route.fulfill({ json: { active: false } })
    : route.fulfill({ status: 419, json: {} }))
  await page.goto('/admin/users')
  await page.getByRole('button', { name: 'Active', exact: true }).click()
  const inactive = page.getByRole('button', { name: 'Inactive', exact: true })
  await expect(inactive).toBeVisible()
  await expect(page.getByRole('alert')).toHaveCount(0)
  await inactive.click()
  await expect(page.getByRole('alert')).toContainText('Session verification failed')
  await expect(inactive).toBeEnabled()
  expect(requests).toBe(4)
})
