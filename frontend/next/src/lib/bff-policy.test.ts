import { test } from 'node:test'
import assert from 'node:assert/strict'
import { allowedPath, sessionCookies, validMutationOrigin, apiOrigin } from './bff-policy'
test('allowlist accepts only expected paths and methods',()=>{
 for (const [method,path] of [
  ['GET','/api/v1/spa/session'],['POST','/api/v1/spa/jobs/25/applications'],
  ['PATCH','/api/v1/spa/applications/7/interviews/12/complete'],
  ['POST','/spa-auth/login'],['GET','/sanctum/csrf-cookie'],
  ['GET','/api/v1/spa/payments/12345678-1234-1234-1234-123456789abc'],
 ]) assert.equal(allowedPath(method,path),true,path)
 for (const [method,path] of [
  ['POST','/api/v1/webhooks/payments/stripe'],['GET','/api/v1/partner/status'],
  ['GET','/spa-auth/logout'],['POST','/api/v1/spa/jobs/../session'],['GET','/api/v1/spa/jobs/%2f'],
  ['GET','//evil.example/api/v1/spa/session'],['POST','/api/v1/spa/session'],
 ]) assert.equal(allowedPath(method,path),false,path)
})
test('BFF excludes non-session cookies and requires the configured origin for every write',()=>{
 process.env.NEXT_APP_ORIGIN='https://next.example.test'
 process.env.LARAVEL_SESSION_COOKIE='jp-session'
 assert.equal(sessionCookies('other=123; XSRF-TOKEN=abc; jp-session=xyz; bearer=fake'),'XSRF-TOKEN=abc; jp-session=xyz')
 assert.equal(validMutationOrigin('POST','https://next.example.test'),true)
 assert.equal(validMutationOrigin('POST','https://evil.example.test'),false)
 assert.equal(validMutationOrigin('DELETE',null),false)
 assert.equal(validMutationOrigin('GET',null),true)
})

test('production BFF rejects an insecure upstream origin',()=>{
 process.env.NEXT_APP_ORIGIN='https://next.example.test'
 process.env.LARAVEL_API_ORIGIN='http://laravel.internal'
 assert.throws(apiOrigin)
 process.env.LARAVEL_API_ORIGIN='https://laravel.example.test'
 assert.equal(apiOrigin(),'https://laravel.example.test')
})
