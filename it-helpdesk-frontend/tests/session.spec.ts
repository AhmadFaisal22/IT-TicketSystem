import { test, expect } from '@playwright/test'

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
  await expect(page.getByRole('cell', { name: 'Password sign-in' })).toBeVisible()
  await page.reload()
  await expect(page.getByRole('cell', { name: 'Password sign-in' })).toBeVisible()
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
