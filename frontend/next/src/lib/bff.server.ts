import 'server-only'
import { allowedCookie, allowedPath, apiOrigin, appOrigin, sessionCookies, validMutationOrigin } from './bff-policy'

const maxBody = 3 * 1024 * 1024
const noStore = { 'Cache-Control': 'private, no-store', 'X-Content-Type-Options': 'nosniff', 'Referrer-Policy': 'no-referrer' }
const fail = (status: number) => Response.json({ message: 'Request could not be completed.' }, { status, headers: noStore })

async function boundedBody(request: Request) {
 if (!request.body) return undefined
 const reader = request.body.getReader()
 const chunks: Uint8Array<ArrayBufferLike>[] = []
 let size = 0
 try {
  while (true) {
   const { done, value } = await reader.read()
   if (done) break
   size += value.byteLength
   if (size > maxBody) { await reader.cancel(); throw new RangeError('Body too large') }
   chunks.push(value)
  }
 } finally { reader.releaseLock() }
 const result = new Uint8Array(size)
 let offset = 0
 for (const chunk of chunks) { result.set(chunk, offset); offset += chunk.byteLength }
 return result
}

export async function proxyLaravel(request: Request) {
 const url = new URL(request.url)
 const method = request.method
 if (!allowedPath(method, url.pathname)) return fail(404)
 if (!validMutationOrigin(method, request.headers.get('origin'))) return fail(403)
 if (url.search.length > 4096) return fail(400)
 const headers = new Headers({
  Accept: 'application/json', Origin: appOrigin(), Referer: appOrigin()+'/',
  'X-Requested-With': 'XMLHttpRequest',
 })
 const cookie = sessionCookies(request.headers.get('cookie'))
 if (cookie) headers.set('cookie', cookie)
 for (const h of ['content-type','x-xsrf-token','x-csrf-token','idempotency-key']) {
  const value = request.headers.get(h)
  if (value) headers.set(h, value)
 }
 if (Number(request.headers.get('content-length')) > maxBody) return fail(413)
 let body: Uint8Array<ArrayBuffer> | undefined
 try { if (method !== 'GET') body = await boundedBody(request) } catch { return fail(413) }
 let upstream: Response
 try {
  upstream = await fetch(apiOrigin()+url.pathname+url.search, {
   method, headers, body, cache: 'no-store', redirect: 'manual', signal: AbortSignal.timeout(15000),
  })
 } catch { return fail(503) }
 // Login and business APIs are JSON only. Never relay arbitrary redirects or HTML.
 if (upstream.status >= 300 && upstream.status < 400) { await upstream.body?.cancel(); return fail(502) }
 const type = upstream.headers.get('content-type') ?? ''
 const pdf = method === 'GET' && /^\/api\/v1\/spa\/(?:resumes\/\d+|applications\/\d+\/cv)$/.test(url.pathname)
 if (upstream.status !== 204 && !/^(application\/json|application\/[^;]+\+json)(?:;|$)/i.test(type) &&
     !(pdf && /^application\/pdf(?:;|$)/i.test(type))) {
  await upstream.body?.cancel(); return fail(502)
 }
 const output = new Headers(noStore)
 if (type) output.set('content-type', type)
 if (pdf && type.startsWith('application/pdf')) output.set('content-disposition','attachment; filename="resume.pdf"')
 for (const name of ['retry-after']) {
  const v=upstream.headers.get(name); if(v) output.set(name,v)
 }
 for (const value of upstream.headers.getSetCookie()) {
  if (allowedCookie(value.split('=',1)[0])) output.append('set-cookie',value)
 }
 return new Response(upstream.status === 204 ? null : upstream.body, { status: upstream.status, headers: output })
}
