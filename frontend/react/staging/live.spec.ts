import { test, expect, type Page } from '@playwright/test'
const env = (name: string) => process.env[name] ?? ''
async function request(page: Page, path: string, method = 'GET', body?: unknown) {
  return page.evaluate(
    async ({ path, method, body }) => {
      if (method !== 'GET') await fetch('/sanctum/csrf-cookie', { credentials: 'same-origin' })
      const raw = document.cookie
        .split('; ')
        .find((v) => v.startsWith('XSRF-TOKEN='))
        ?.slice(11)
      const res = await fetch(path, {
        method,
        credentials: 'same-origin',
        headers: {
          Accept: 'application/json',
          'Content-Type': 'application/json',
          ...(raw ? { 'X-XSRF-TOKEN': decodeURIComponent(raw) } : {}),
        },
        ...(body ? { body: JSON.stringify(body) } : {}),
      })
      return { status: res.status, data: await res.json().catch(() => null) }
    },
    { path, method, body },
  )
}
test('real session, tenant isolation, password-confirmed quote and private Reverb subscription', async ({
  page,
}) => {
  const email = env('STAGING_RECRUITER_EMAIL'),
    password = env('STAGING_RECRUITER_PASSWORD'),
    own = env('STAGING_OWN_COMPANY_ID'),
    foreign = env('STAGING_FOREIGN_COMPANY_ID'),
    job = env('STAGING_PROMOTION_JOB_ID')
  expect(
    Boolean(email && password && own && foreign && job),
    'Configure dedicated verified staging fixtures',
  ).toBe(true)
  expect(own).not.toBe(foreign)
  await page.goto('/login')
  expect((await request(page, '/api/v1/spa/session')).status).toBe(401)
  const login = await request(page, '/spa-auth/login', 'POST', { email, password })
  expect(login.status).toBe(200)
  expect(login.data.data.two_factor, 'Use a dedicated non-MFA fixture for this smoke test').toBe(
    false,
  )
  const session = await request(page, '/api/v1/spa/session')
  expect(session.status).toBe(200)
  expect(session.data.data.roles).toContain('recruiter')
  expect((await request(page, '/api/v1/spa/companies/' + own + '/jobs')).status).toBe(200)
  expect((await request(page, '/api/v1/spa/companies/' + foreign + '/jobs')).status).toBe(403)
  expect((await request(page, '/api/v1/spa/companies/' + foreign + '/members')).status).toBe(403)
  expect((await request(page, '/api/v1/spa/jobs/' + job + '/promotion')).status).toBe(423)
  expect((await request(page, '/spa-auth/confirm-password', 'POST', { password })).status).toBe(204)
  expect((await request(page, '/api/v1/spa/jobs/' + job + '/promotion')).status).toBe(200)
  // A real private channel must be authenticated and subscribed over WebSocket.
  const subscribed = new Promise<void>((resolve) =>
    page.on('websocket', (ws) =>
      ws.on('framereceived', (frame) => {
        const data = typeof frame.payload === 'string' ? frame.payload : frame.payload.toString()
        if (
          data.includes('pusher_internal:subscription_succeeded') &&
          data.includes('private-users.' + session.data.data.id + '.applications')
        )
          resolve()
      }),
    ),
  )
  await page.goto('/recruiter')
  await expect(page.getByRole('heading', { name: 'Recruiter dashboard' })).toBeVisible()
  await subscribed
  expect(
    (
      await request(page, '/broadcasting/auth', 'POST', {
        socket_id: '1.2',
        channel_name: 'private-companies.' + foreign + '.recruitment',
      })
    ).status,
  ).toBe(403)
  // No charge or capture is performed by this smoke test.
  const order = env('STAGING_PAYMENT_ORDER_ID')
  if (order) expect((await request(page, '/api/v1/spa/payments/' + order)).status).toBe(200)
  expect((await request(page, '/spa-auth/logout', 'DELETE')).status).toBe(200)
  expect((await request(page, '/api/v1/spa/session')).status).toBe(401)
})
