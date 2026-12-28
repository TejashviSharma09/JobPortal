import { defineConfig, devices } from '@playwright/test'
const baseURL = process.env.STAGING_REACT_URL
if (!baseURL || new URL(baseURL).protocol !== 'https:')
  throw new Error('Set STAGING_REACT_URL to the HTTPS staging origin.')
export default defineConfig({
  testDir: './staging',
  use: { baseURL, trace: 'off', screenshot: 'off', video: 'off' },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  workers: 1,
  retries: 0,
})
