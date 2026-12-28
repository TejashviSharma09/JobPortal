import 'server-only'
import { cookies } from 'next/headers'
import { redirect } from 'next/navigation'
import { apiOrigin, appOrigin, sessionCookies } from './bff-policy'
import { sessionSchema } from './api/contracts'
import type { Role } from '@/features/auth/session'

export async function requireRole(role: Role) {
 const cookie = sessionCookies((await cookies()).toString())
 if (!cookie) redirect('/login?returnTo='+encodeURIComponent('/'+role))
 const result = await fetch(apiOrigin()+'/api/v1/spa/session', {
  headers: { Accept: 'application/json', Cookie: cookie, Origin: appOrigin(), Referer: appOrigin()+'/', 'X-Requested-With': 'XMLHttpRequest' },
  cache: 'no-store', redirect: 'manual', signal: AbortSignal.timeout(10000),
 })
 if (result.status === 401) redirect('/login?returnTo='+encodeURIComponent('/'+role))
 if (result.status === 403) redirect('/verify-email')
 if (!result.ok) throw new Error('Session service unavailable')
 const { data } = sessionSchema.parse(await result.json())
 if (!data.roles.includes(role)) redirect('/forbidden')
 return data
}
