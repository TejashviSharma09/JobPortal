import type { z } from 'zod'
import { parseOrigin } from './origin'

export class LaravelReadError extends Error {
  constructor(public readonly status: number) {
    super('The job portal request could not be completed.')
  }
}

// Only fixed anonymous GET paths; no forwarded browser cookies, credentials,
// custom target URL, redirect following, or mutations.
export function createPublicClient(origin: string, request: typeof fetch = fetch) {
  const trusted = parseOrigin(origin)
  return async function read<T>(path: string, schema: z.ZodType<T>, query?: URLSearchParams): Promise<T> {
    if (!/^\/api\/v1\/(?:jobs(?:\/[1-9]\d*)?|spa\/companies\/[1-9]\d*)$/.test(path)) {
      throw new LaravelReadError(400)
    }
    const url = new URL(path, trusted)
    if (query) url.search = query.toString()
    let response: Response
    try {
      response = await request(url, {
        method: 'GET',
        headers: { Accept: 'application/json' },
        cache: 'no-store',
        credentials: 'omit',
        redirect: 'error',
        signal: AbortSignal.timeout(10000),
      })
    } catch {
      throw new LaravelReadError(503)
    }
    if (!response.ok) throw new LaravelReadError(response.status)
    let payload: unknown
    try {
      payload = await response.json()
    } catch {
      throw new LaravelReadError(502)
    }
    const result = schema.safeParse(payload)
    if (!result.success) throw new LaravelReadError(502)
    return result.data
  }
}
