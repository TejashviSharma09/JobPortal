import type { Metadata } from 'next'
import { parseOrigin } from './origin'
import type { z } from 'zod'
import type { jobDetailSchema } from './api/contracts'
export function canonicalOrigin() {
 if (process.env.NEXT_CANONICAL_PUBLIC !== '1') return null
 const origin = parseOrigin(process.env.NEXT_APP_ORIGIN ?? 'http://localhost:3000')
 return origin.protocol === 'https:' ? origin.origin : null
}
export function publicMetadata(path: string, title: string, description?: string, index = true): Metadata {
 const origin = canonicalOrigin()
 return {
  title, description: description?.replace(/\s+/g,' ').trim().slice(0, 160),
  robots: { index: !!origin && index, follow: !!origin },
  alternates: origin ? { canonical: origin+path } : undefined,
  openGraph: origin ? { title, description: description?.slice(0,160), url: origin+path, type: 'website' } : undefined,
 }
}
export function jobPosting(job: z.infer<typeof jobDetailSchema>['data']) {
 const origin=canonicalOrigin()
 // Do not invent publication dates, location restrictions or organization.
 if (!origin || !job.published_at || !job.description || !job.company || job.work_arrangement === 'remote' ||
  !job.location.city || !job.location.country_code) return null
 return {
  '@context':'https://schema.org','@type':'JobPosting', title:job.title, description:job.description,
  datePosted:job.published_at, validThrough:job.expires_at ?? undefined,
  url:origin+'/jobs/'+job.id,
  hiringOrganization:{'@type':'Organization',name:job.company.name},
  jobLocation:{'@type':'Place',address:{'@type':'PostalAddress',addressLocality:job.location.city,
   addressRegion:job.location.region ?? undefined,addressCountry:job.location.country_code}},
 }
}
export const safeJsonLd = (value: unknown) => JSON.stringify(value).replace(/</g,'\\u003c')
