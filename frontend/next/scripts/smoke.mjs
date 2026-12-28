import assert from 'node:assert/strict'
import { createServer } from 'node:http'
import { spawn } from 'node:child_process'
import { once } from 'node:events'
import { setTimeout as wait } from 'node:timers/promises'

const job = {
  id: 42, title: 'SSR Test Engineer',
  company: { id: 7, name: 'Example Company' },
  location: { city: 'Jaipur', region: 'Rajasthan', country_code: 'IN', legacy_label: null },
  category: { name: 'Engineering' }, work_arrangement: 'remote', employment_type: 'full_time',
  description: 'Public description <script>alert("unsafe")</script>',
  skills: [{ id: 1, name: 'TypeScript' }],
}
const seen = []
const upstream = createServer((req, res) => {
  const url = new URL(req.url, 'http://localhost')
  seen.push({ url, cookie: req.headers.cookie, authorization: req.headers.authorization })
  res.setHeader('Content-Type', 'application/json')
  let payload
  if (url.pathname === '/api/v1/jobs') {
    payload = { data: [job], meta: { current_page: Number(url.searchParams.get('page') || 1), last_page: 2, total: 16 } }
  } else if (url.pathname === '/api/v1/jobs/42') {
    payload = { data: job }
  } else if (url.pathname === '/api/v1/spa/companies/7') {
    payload = { data: { id: 7, name: 'Example Company', description: 'Company profile' } }
  } else {
    res.statusCode = 404
    payload = { message: 'Not found' }
  }
  res.end(JSON.stringify(payload))
})

async function listen(server) {
  server.listen(0, '127.0.0.1')
  await once(server, 'listening')
  return server.address().port
}
const upstreamPort = await listen(upstream)
const reserve = createServer()
const nextPort = await listen(reserve)
await new Promise((resolve) => reserve.close(resolve))
const child = spawn(process.execPath, ['.next/standalone/server.js'], {
  env: { ...process.env, HOSTNAME: '127.0.0.1', PORT: String(nextPort), NEXT_TELEMETRY_DISABLED: '1',
    LARAVEL_API_ORIGIN: 'http://127.0.0.1:' + upstreamPort, REACT_FRONTEND_ORIGIN: 'https://react.example.test' },
  stdio: ['ignore', 'pipe', 'pipe'],
})
let log = ''
child.stdout.on('data', (data) => { log += data })
child.stderr.on('data', (data) => { log += data })
const base = 'http://127.0.0.1:' + nextPort
const get = (path, init = {}) => fetch(base + path, { ...init, signal: AbortSignal.timeout(10000), redirect: 'manual' })
try {
  let ready = false
  for (let i = 0; i < 80; i++) {
    if (child.exitCode !== null) break
    try {
      const response = await get('/robots.txt')
      if (response.ok) { await response.text(); ready = true; break }
    } catch { /* Wait for server startup. */ }
    await wait(250)
  }
  assert.ok(ready, 'Next server failed to start')

  const home = await get('/')
  assert.equal(home.status, 307)
  assert.equal(home.headers.get('location'), '/jobs')

  const list = await get('/jobs?q=React&arrangement=remote&page=2', {
    headers: { Cookie: 'private=fake', Authorization: 'Bearer fake' },
  })
  assert.equal(list.status, 200)
  assert.match(list.headers.get('x-robots-tag'), /noindex/)
  const html = await list.text()
  assert.match(html, /SSR Test Engineer/)
  assert.match(html.replace(/<!--.*?-->/g, ''), /Page 2 of 2/)
  assert.ok(seen.some(({ url }) => url.pathname === '/api/v1/jobs' &&
    url.searchParams.get('search') === 'React' &&
    url.searchParams.get('page') === '2' &&
    url.searchParams.get('work_arrangement') === 'remote'))
  assert.ok(seen.every((request) => !request.cookie && !request.authorization))

  const detail = await get('/jobs/42')
  assert.equal(detail.status, 200)
  const detailHtml = await detail.text()
  assert.match(detailHtml, /<h1[^>]*>SSR Test Engineer<\/h1>/)
  assert.match(detailHtml, /https:\/\/react\.example\.test\/jobs\/42/)
  assert.doesNotMatch(detailHtml, /<script>alert\("unsafe"\)<\/script>/)

  const company = await get('/companies/7')
  assert.equal(company.status, 200)
  assert.match(await company.text(), /Company profile/)

  for (const path of ['/jobs/999', '/jobs/not-a-number', '/companies/999']) {
    const response = await get(path)
    assert.equal(response.status, 404, path)
    assert.match(await response.text(), /Page not found/)
  }
  const asset = html.match(/(?:href|src)="(\/_next\/static\/[^"]+\.css)"/)?.[1]
  assert.ok(asset, 'SSR HTML must reference a stylesheet')
  assert.equal((await get(asset)).status, 200)
  console.log('Passed: real Next server SSR, redirects, public 404s, noindex, asset serving, filters, credential isolation.')
} catch (error) {
  console.error(log)
  throw error
} finally {
  child.kill('SIGTERM')
  upstream.closeAllConnections()
  await new Promise((resolve) => upstream.close(resolve))
}
