import type { NextConfig } from 'next'

const indexed = process.env.NEXT_CANONICAL_PUBLIC === '1' && (process.env.NEXT_APP_ORIGIN ?? '').startsWith('https://')
const config: NextConfig = {
  output: 'standalone',
  turbopack: { root: process.cwd() },
  outputFileTracingRoot: process.cwd(),
  poweredByHeader: false,
  async headers() {
    return [
      {
        source: '/:path*',
        headers: [
          ...(!indexed ? [{ key: 'X-Robots-Tag', value: 'noindex, nofollow' }] : []),
          { key: 'X-Frame-Options', value: 'DENY' },
          { key: 'Content-Security-Policy', value: "base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'" },
          { key: 'Permissions-Policy', value: 'camera=(), microphone=(), geolocation=()' },
          { key: 'X-Content-Type-Options', value: 'nosniff' },
          { key: 'Referrer-Policy', value: 'strict-origin-when-cross-origin' },
        ],
      },
      { source: '/:area(candidate|recruiter|admin|login|register|forgot-password|reset-password|social-signup|verify-email|forbidden|api|spa-auth|sanctum|broadcasting)/:path*', headers: [{ key: 'X-Robots-Tag', value: 'noindex, nofollow' }, { key: 'Cache-Control', value: 'private, no-store' }, { key: 'Referrer-Policy', value: 'no-referrer' }] },
    ]
  },
}

export default config
