import { parseOrigin } from './origin'

export const appOrigin = () => parseOrigin(process.env.NEXT_APP_ORIGIN ?? 'http://localhost:3000').origin
export const apiOrigin = () => {
 const url = parseOrigin(process.env.LARAVEL_API_ORIGIN ?? 'http://localhost:8000')
 // Laravel trusts its APP_URL host and generates signed links using the
 // actual request scheme. Never synthesize Host or forwarded-proto headers.
 if (appOrigin().startsWith('https:') && url.protocol !== 'https:') {
  throw new Error('Use the canonical Laravel HTTPS origin in production.')
 }
 return url.origin
}
// Only explicitly exposed first-party routes. Numeric and UUID identifiers
// cannot be used to smuggle a different path or a traversal into the upstream.
const i = '[1-9]\\d*'
const u = '[0-9a-fA-F]{8}(?:-[0-9a-fA-F]{4}){3}-[0-9a-fA-F]{12}'
const spa = '/api/v1/spa/'
const paths: Record<string, string[]> = {
 GET: [
  '/sanctum/csrf-cookie', '/spa-auth/(?:providers|social-signup)',
  '/api/v1/me/saved-jobs',
  spa+'(?:session|profile|resumes|applications|interviews|notifications|recruiting-companies|admin|catalog|candidate/history|saved-searches|recommendations|invitations)',
  spa+'companies/'+i+'/(?:jobs|applications|counts|payments|manage|members|invitations)',
  spa+'jobs/'+i+'/(?:manage|promotion)', spa+'applications/'+i+'/(?:history|review|interviews|cv)',
  spa+'resumes/'+i, spa+'admin/(?:companies|jobs|reports|audit)', spa+'payments/'+u,
 ],
 POST: [
  '/spa-auth/(?:login|register|two-factor|locale|forgot-password|reset-password|confirm-password|verify-email|social-signup/email|social-signup/finish)',
  '/spa-auth/social/(?:google|github|facebook|linkedin|x)/(?:login|signup)',
  '/broadcasting/auth', '/api/v1/me/saved-jobs',
  spa+'(?:resumes|jobs|saved-searches|candidate-history/(?:education|work))',
  spa+'jobs/'+i+'/(?:applications|duplicate|promotion)', spa+'companies/'+i+'/(?:members|invitations)',
  spa+'invitations/'+i+'/accept', spa+'applications/'+i+'/(?:notes|interviews)', spa+'payments/'+u+'/reconcile',
 ],
 PATCH: [
  spa+'(?:profile|recommendations)', spa+'jobs/'+i+'(?:/(?:submit|close|restore|publish|reject|cancel-review|bulk-status))?',
  spa+'applications/'+i+'/(?:withdraw|status|interviews/'+i+'(?:/(?:cancel|complete))?)',
  spa+'notifications/'+u+'/read', spa+'candidate-history/(?:education|work)/'+i, spa+'saved-searches/'+i,
  spa+'companies/'+i+'/(?:manage|members/'+i+')', spa+'admin/companies/'+i+'/verification',
  spa+'admin/jobs/'+i+'/hold', spa+'admin/reports/'+i+'/resolve',
 ],
 PUT: [spa+'applications/'+i+'/evaluation'],
 DELETE: ['/spa-auth/logout', spa+'(?:saved-jobs|jobs|saved-searches)/'+i,
  spa+'candidate-history/(?:education|work)/'+i, spa+'companies/'+i+'/invitations/'+i],
}
export function allowedPath(method: string, path: string) {
 return (paths[method] ?? []).some(p => new RegExp('^'+p+'$').test(path))
}
export function allowedCookie(name: string) {
 return name === 'XSRF-TOKEN' || name === (process.env.LARAVEL_SESSION_COOKIE || 'laravel-session')
}
export function sessionCookies(raw: string | null) {
 return (raw ?? '').split(';').map(v => v.trim()).filter(v => {
  const pos=v.indexOf('=')
  return pos > 0 && allowedCookie(v.slice(0,pos))
 }).join('; ')
}
export function validMutationOrigin(method: string, origin: string | null) {
 return method === 'GET' || origin === appOrigin()
}
