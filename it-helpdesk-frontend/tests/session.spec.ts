import { test, expect } from '@playwright/test'

test('a confirmed transfer appears in history immediately and survives a reload', async ({ page }) => {
  await page.goto('/login')
  await page.locator('#email').fill('session@example.test')
  await page.locator('input[type=password]').fill(process.env.HELPDESK_BROWSER_PASSWORD!)
  await page.locator('button[type=submit]').click()
  await page.getByRole('link', { name: 'Tickets', exact: true }).click()
  await page.getByRole('table').getByText('Browser transfer test', { exact: true }).click()
  const assignee = page.getByLabel('Assignee', { exact: true })
  await assignee.selectOption({ label: 'IT colleague' })
  const dialog = page.getByRole('dialog', { name: 'Reassign ticket' })
  await expect(dialog).toContainText('Browser fixture')
  await expect(dialog).toContainText('IT colleague')
  await dialog.getByLabel('Reassignment reason (optional)').fill('  Check the switch port.  ')
  const saved = page.waitForResponse('**/api/tickets/*/assign')
  await dialog.getByRole('button', { name: 'Confirm reassignment' }).click()
  expect((await saved).status()).toBe(200)
  const history = page.getByRole('listitem').filter({ hasText: 'changed the assignee' })
  await expect(history).toContainText('Browser fixture → IT colleague')
  await expect(history).toContainText('Check the switch port.')
  await page.reload()
  await expect(assignee.locator('option:checked')).toHaveText('IT colleague')
  await expect(history).toHaveCount(1)
  await expect(history).toContainText('Check the switch port.')
})

test('Laravel creates an HttpOnly session, restores it and revokes it on logout', async ({ page, context, browser, baseURL }) => {
  await page.goto('/login')
  await page.locator('#email').fill('session@example.test')
  await page.locator('input[type=password]').fill(process.env.HELPDESK_BROWSER_PASSWORD!)
  const loggedIn = page.waitForResponse('**/api/auth/login')
  await page.locator('button[type=submit]').click()
  const login = await loggedIn
  expect(login.status()).toBe(200)
  expect(await login.json()).not.toHaveProperty('token')
  expect(login.request().headers().authorization).toBeUndefined()
  await page.getByRole('link', { name: 'Security log', exact: true }).click()
  const latestSignIn = page.getByRole('cell', { name: 'Password sign-in' }).first()
  await expect(latestSignIn).toBeVisible()
  await page.reload()
  await expect(latestSignIn).toBeVisible()
  const session = (await context.cookies()).find(cookie => cookie.name === 'it_helpdesk_session')!
  expect(session.httpOnly).toBe(true)
  expect(session.sameSite).toBe('Lax')
  expect(await page.evaluate(() => document.cookie)).not.toContain('it_helpdesk_session')
  expect(await page.evaluate(() => localStorage.getItem('token'))).toBeNull()
  await page.getByRole('button', { name: 'Logout' }).click()
  await expect(page).toHaveURL('/login')
  const previousBrowser = await browser.newContext({ baseURL })
  try {
    await previousBrowser.addCookies([session])
    const response = await previousBrowser.request.get('/api/auth/me', {
      headers: { Origin: baseURL!, Accept: 'application/json' },
    })
    expect(response.status()).toBe(401)
  } finally {
    await previousBrowser.close()
  }
})
