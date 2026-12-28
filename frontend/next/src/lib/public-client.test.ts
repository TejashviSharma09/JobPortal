import { test } from 'node:test'
import assert from 'node:assert/strict'
import { createPublicClient, LaravelReadError } from './public-client'
import { jobsSchema } from './contracts'
import { parseOrigin } from './origin'

const payload = { data: [], meta: { current_page: 1, last_page: 1, total: 0 } }

test('anonymous request uses fixed origin and no-store, no cookies or redirects', async () => {
  const fake: typeof fetch = async (input, init) => {
    assert.equal(String(input), 'https://api.example.test/api/v1/jobs?page=2')
    assert.equal(init?.credentials, 'omit')
    assert.equal(init?.cache, 'no-store')
    assert.equal(init?.redirect, 'error')
    assert.deepEqual(init?.headers, { Accept: 'application/json' })
    return Response.json(payload)
  }
  const read = createPublicClient('https://api.example.test', fake)
  assert.deepEqual(await read('/api/v1/jobs', jobsSchema, new URLSearchParams({ page: '2' })), payload)
  await assert.rejects(read('/api/v1/spa/session', jobsSchema), { status: 400 })
  await assert.rejects(read('//evil.example.test/api/v1/jobs', jobsSchema), { status: 400 })
})

test('reject malformed origin and distinguish unavailable, missing and invalid response', async () => {
  for (const invalid of ['https://name:pw@example.test', 'https://example.test/path', 'file:///tmp/a', 'https://example.test/?q=x']) {
    assert.throws(() => parseOrigin(invalid))
  }
  const cases: [typeof fetch, number][] = [
    [async () => new Response('', { status: 404 }), 404],
    [async () => Response.json({ unexpected: 'body' }), 502],
    [async () => { throw new Error('network failure') }, 503],
  ]
  for (const [fake, status] of cases) {
    await assert.rejects(createPublicClient('https://api.example.test', fake)('/api/v1/jobs', jobsSchema),
      (err: unknown) => err instanceof LaravelReadError && err.status === status)
  }
})
