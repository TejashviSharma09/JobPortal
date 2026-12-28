import type { Metadata } from 'next'
import { publicMetadata, canonicalOrigin } from '@/lib/seo'
import type { SearchParams } from '@/lib/job-query'
import { JobResults } from '@/components/job-results'
export const dynamic = 'force-dynamic'
export async function generateMetadata({searchParams}: {searchParams: Promise<SearchParams>}): Promise<Metadata> {
 const q = await searchParams
 const m=publicMetadata('/jobs','Explore jobs','Browse current job listings.',Object.keys(q).length===0)
 const origin=canonicalOrigin()
 if (m.alternates && origin) m.alternates.languages={en:origin+'/jobs',hi:origin+'/hi/jobs'}
 return m
}
export default function JobsPage({searchParams}: {searchParams: Promise<SearchParams>}) {return <JobResults searchParams={searchParams} />}
