import type { MetadataRoute } from 'next'
import { canonicalOrigin } from '@/lib/seo'
import { listJobs } from '@/lib/jobs.server'
import { parseJobQuery } from '@/lib/job-query'
export const dynamic = 'force-dynamic'
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
 const origin=canonicalOrigin()
 if(!origin) return []
 const result: MetadataRoute.Sitemap = [{url:origin+'/jobs'},{url:origin+'/hi/jobs'},{url:origin+'/career-guide'}]
 const ids = new Set<number>(), companies = new Set<number>()
 // Bound load; expand to paginated sitemap index before catalogue exceeds 750 jobs.
 for(let page=1;page<=50;page++){
  const r=await listJobs(parseJobQuery({page:String(page)}))
  for(const j of r.data){ ids.add(j.id); if(j.company) companies.add(j.company.id) }
  if(page>=r.meta.last_page) break
 }
 return [...result,...Array.from(ids,id=>({url:origin+'/jobs/'+id})), ...Array.from(companies,id=>({url:origin+'/companies/'+id}))]
}
