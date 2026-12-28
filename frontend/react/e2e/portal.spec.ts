import { test, expect } from '@playwright/test'

test('public detail, deep link and protected route (mock backend)', async ({ page }) => {
  const job = {
    id: 1,
    title: 'Frontend Engineer',
    company: { id: 1, name: 'Example Company' },
    category: { name: 'Technology' },
    location: { city: 'Jaipur', region: null, country_code: 'IN', legacy_label: null },
    employment_type: 'full_time',
    work_arrangement: 'remote',
    description: 'Example description',
    skills: [],
  }
  await page.route('**/spa-auth/providers', (route) => route.fulfill({ json: { data: [] } }))
  await page.route('**/api/v1/**', async (route) => {
    const path = new URL(route.request().url()).pathname
    if (path.endsWith('/spa/session')) return route.fulfill({ status: 401, json: {} })
    if (path.endsWith('/jobs/1')) return route.fulfill({ json: { data: job } })
    if (path.endsWith('/jobs'))
      return route.fulfill({
        json: { data: [job], meta: { total: 1, current_page: 1, last_page: 1 } },
      })
    return route.fulfill({ status: 404, json: {} })
  })
  await page.goto('/jobs?arrangement=remote')
  await expect(page.getByRole('combobox', { name: 'Work arrangement' })).toHaveValue('remote')
  await page.getByRole('link', { name: job.title }).click()
  await expect(page.getByRole('heading', { name: job.title })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Sign in to apply or save' })).toBeVisible()
  await page.goto('/admin')
  await expect(page.getByRole('heading', { name: 'Sign in' })).toBeVisible()
})
