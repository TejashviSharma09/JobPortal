import { z } from 'zod'
import { envelope, get } from '@/lib/api/client'

export const seoSchema = z.object({
  title: z.string(),
  description: z.string(),
  canonical: z.url().nullable(),
  robots: z.enum(['index,follow', 'noindex,follow', 'noindex,nofollow']),
  locale: z.enum(['en', 'hi']),
  alternates: z.record(z.string(), z.url()),
  structured_data: z.array(z.record(z.string(), z.unknown())),
  status: z.number().int(),
})
export type SeoMetadata = z.infer<typeof seoSchema>
export const publicPath = (path: string) =>
  /^\/(?:jobs(?:\/[1-9]\d{0,18})?|hi\/jobs|companies\/[1-9]\d{0,18})$/.test(path)

export function fetchSeo(path: string, filtered: boolean, signal?: AbortSignal) {
  return get('/api/v1/seo/page', envelope(seoSchema), signal, {
    path,
    filtered: filtered ? 1 : 0,
  })
}

export function applyMetadata(data: SeoMetadata) {
  document.title = data.title
  document.documentElement.lang = data.locale
  // Remove only metadata owned by this feature, including the initial server shell.
  document.head.querySelectorAll('[data-seo]').forEach((node) => node.remove())
  function element(tag: string, attributes: Record<string, string>, content?: string) {
    const node = document.createElement(tag)
    node.setAttribute('data-seo', '')
    Object.entries(attributes).forEach(([key, value]) => node.setAttribute(key, value))
    if (content !== undefined) node.textContent = content
    document.head.appendChild(node)
  }
  function meta(name: string, content: string, attribute = 'name') {
    element('meta', { [attribute]: name, content })
  }
  meta('robots', data.robots)
  meta('description', data.description)
  if (data.canonical) {
    element('link', { rel: 'canonical', href: data.canonical })
    meta('og:url', data.canonical, 'property')
  }
  meta('og:title', data.title, 'property')
  meta('og:description', data.description, 'property')
  meta('og:type', 'website', 'property')
  meta('twitter:card', 'summary')
  meta('twitter:title', data.title)
  meta('twitter:description', data.description)
  Object.entries(data.alternates).forEach(([hreflang, href]) =>
    element('link', { rel: 'alternate', hreflang, href }),
  )
  data.structured_data.forEach((schema) =>
    element('script', { type: 'application/ld+json' }, JSON.stringify(schema)),
  )
}

export const privateMetadata = (locale: 'en' | 'hi' = 'en'): SeoMetadata => ({
  title: 'JobPortal',
  description: '',
  canonical: null,
  robots: 'noindex,nofollow',
  locale,
  alternates: {},
  structured_data: [],
  status: 200,
})
