import type { MetadataRoute } from 'next'
import { canonicalOrigin } from '@/lib/seo'
export const dynamic = 'force-dynamic'
export default function robots(): MetadataRoute.Robots {
 const origin=canonicalOrigin()
 return { rules:{userAgent:'*',allow:'/'}, ...(origin ? {sitemap:origin+'/sitemap.xml'} : {}) }
}
