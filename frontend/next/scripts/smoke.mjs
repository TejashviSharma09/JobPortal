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
  seen.push({ url, cookie: req.headers.cookie, authorization: req.headers.authorization, origin:req.headers.origin, csrf:req.headers['x-xsrf-token'], method:req.method })
  res.setHeader('Content-Type', 'application/json')
  let payload
  if (url.pathname === '/sanctum/csrf-cookie') {
    res.statusCode=204
    res.setHeader('Set-Cookie',['XSRF-TOKEN=csrf; Path=/; SameSite=Lax','laravel-session='+(req.headers.cookie?.includes('laravel-session=valid')?'valid':'anonymous')+'; Path=/; HttpOnly; SameSite=Lax','irrelevant=reject; Path=/'])
    return res.end()
  } else if (url.pathname === '/api/v1/spa/session') {
    if (req.headers.cookie?.includes('laravel-session=valid')) payload={data:{id:1,name:'Test Candidate',email:'test@example.test',roles:['candidate']}}
    else {res.statusCode=401;payload={message:'Unauthenticated'}}
  } else if(url.pathname === '/spa-auth/login') {
    if(req.headers['x-xsrf-token']!=='csrf') {res.statusCode=419;payload={message:'CSRF mismatch'}}
    else {res.setHeader('Set-Cookie','laravel-session=valid; Path=/; HttpOnly; SameSite=Lax');payload={data:{two_factor:false}}}
  } else if (url.pathname === '/spa-auth/logout') {
    res.setHeader('Set-Cookie','laravel-session=; Path=/; Max-Age=0; HttpOnly; SameSite=Lax')
    payload={data:{authenticated:false}}
  } else if (url.pathname === '/spa-auth/providers') {
    payload={data:[]}
  } else if (url.pathname === '/api/v1/spa/resumes') {
    payload={data:[{id:2,name:'Example resume',size:100}]}
  } else if (url.pathname === '/api/v1/spa/profile') {
    payload={data:{headline:'Candidate headline',experience_months:12,visibility:'private'}}
  } else if (req.method==='POST' && ['/api/v1/me/saved-jobs','/api/v1/spa/jobs/42/applications'].includes(url.pathname)) {
    if(req.headers['x-xsrf-token']!=='csrf' || !req.headers.cookie?.includes('laravel-session=valid')) {res.statusCode=419;payload={message:'CSRF mismatch'}}
    else {res.statusCode=204;return res.end()}
  } else if (['/api/v1/spa/applications','/api/v1/spa/interviews','/api/v1/spa/notifications','/api/v1/me/saved-jobs'].includes(url.pathname)) {
    payload={data:[],meta:{current_page:1,last_page:1,total:0}}
  } else if (url.pathname === '/api/v1/jobs') {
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
    LARAVEL_API_ORIGIN: 'http://127.0.0.1:' + upstreamPort, REACT_FRONTEND_ORIGIN: 'https://react.example.test', NEXT_APP_ORIGIN: 'http://127.0.0.1:'+nextPort, LARAVEL_SESSION_COOKIE:'laravel-session', NEXT_CANONICAL_PUBLIC:'0' },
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
  assert.match(detailHtml, /Loading application options/)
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
  const noSession=await get('/candidate')
  assert.equal(noSession.status,307)
  assert.match(noSession.headers.get('location'),/login/)
  const session=await get('/api/v1/spa/session',{headers:{Cookie:'laravel-session=valid; irrelevant=secret', Authorization:'Bearer blocked'}})
  assert.equal(session.status,200)
  assert.equal((await session.json()).data.id,1)
  assert.match(session.headers.get('cache-control'),/no-store/)
  assert.equal(seen.at(-1).cookie,'laravel-session=valid')
  assert.equal(seen.at(-1).authorization,undefined)
  const unauthorizedRole=await get('/recruiter',{headers:{Cookie:'laravel-session=valid'}})
  assert.equal(unauthorizedRole.status,307)
  assert.match(unauthorizedRole.headers.get('location'),/forbidden/)
  const csrf=await get('/sanctum/csrf-cookie')
  assert.equal(csrf.status,204)
  assert.equal(csrf.headers.getSetCookie().length,2)
  const before=seen.length
  for(const [path,method,origin] of [
    ['/spa-auth/login','POST','https://evil.example.test'],
    ['/api/v1/webhooks/payments/stripe','POST',base],
    ['/spa-auth/login','POST',undefined],
  ]) {
    const denied=await get(path,{method,headers:{...(origin?{Origin:origin}:{})}})
    assert.ok([403,404].includes(denied.status))
  }
  assert.equal(seen.length,before)
  const login=await get('/spa-auth/login',{method:'POST',headers:{Origin:base,Cookie:'XSRF-TOKEN=csrf; laravel-session=valid','Content-Type':'application/json','X-XSRF-TOKEN':'csrf'},body:JSON.stringify({email:'test@example.test',password:'not-a-real-password'})})
  assert.equal(login.status,200)
  assert.equal(seen.at(-1).csrf,'csrf')
  assert.equal(seen.at(-1).origin,base)
  if(process.env.NEXT_BROWSER_SMOKE==='1') {
    const {chromium}=await import('@playwright/test')
    const browser=await chromium.launch({headless:true,...(process.env.CHROMIUM_PATH?{executablePath:process.env.CHROMIUM_PATH}:{}),args:['--no-sandbox']})
    try {
      const page=await browser.newPage()
      const errors=[]
      page.on('pageerror',e=>errors.push(e.message))
      await page.goto(base+'/jobs/42')
      await page.getByRole('link',{name:'Sign in to apply or save'}).click()
      await page.getByLabel('Email',{exact:true}).fill('test@example.test')
      await page.getByLabel('Password',{exact:true}).fill('not-a-real-password')
      await page.getByRole('button',{name:'Sign in',exact:true}).click()
      await page.waitForURL(base+'/jobs/42')
      await page.getByRole('button',{name:'Save job'}).click()
      await page.getByText('Job saved.',{exact:true}).waitFor()
      await page.getByLabel('Expected salary').fill('50000')
      await page.getByLabel('Saved resume').selectOption('2')
      await page.getByRole('button',{name:'Submit application'}).click()
      await page.getByText('Application submitted.',{exact:true}).waitFor()
      await page.getByRole('link',{name:'Candidate',exact:true}).click()
      await page.getByRole('heading',{name:'Candidate dashboard'}).waitFor()
      await page.getByRole('button',{name:'Sign out',exact:true}).click()
      await page.waitForURL(base+'/jobs')
      await page.goto(base+'/candidate')
      await page.waitForURL(base+'/login?returnTo=%2Fcandidate')
      assert.deepEqual(errors,[])
      console.log('Passed: browser sign-in, authenticated job save/application, candidate dashboard and sign-out.')
    } finally {await browser.close()}
  }
  console.log('Passed: session isolation, CSRF, cookie filtering, private role guard, prohibited routes.')
  console.log('Passed: real Next server SSR, redirects, public 404s, noindex, asset serving, filters, credential isolation.')
} catch (error) {
  console.error(log)
  throw error
} finally {
  child.kill('SIGTERM')
  upstream.closeAllConnections()
  await new Promise((resolve) => upstream.close(resolve))
}
