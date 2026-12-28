import type { MetadataRoute } from 'next'

export default function robots(): MetadataRoute.Robots {
  // Crawlers may see the noindex header; no sitemap before canonical cutover.
  return { rules: { userAgent: '*', allow: '/' } }
}
