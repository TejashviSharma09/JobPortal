// VITE_* values are public at build time; never store credentials here.
export const appName = import.meta.env.VITE_APP_NAME?.trim() || 'JobPortal'

// Absolute origin is an explicit deployment decision; app paths never come from API data.
export function bladeUrl(path: string) {
  if (!path.startsWith('/') || path.startsWith('//')) throw new Error('Invalid Blade path')
  const origin = import.meta.env.VITE_BLADE_ORIGIN || 'http://localhost:8000'
  const parsed = new URL(origin)
  if (!['http:', 'https:'].includes(parsed.protocol) || parsed.username || parsed.password)
    throw new Error('Invalid Blade origin')
  return new URL(path, parsed.origin).href
}
