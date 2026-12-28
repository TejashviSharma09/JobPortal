'use server'
import { redirect } from 'next/navigation'
import { parseJobQuery,jobsHref } from '@/lib/job-query'
export async function searchJobs(form: FormData) {
 const data: Record<string,string> = {}
 for(const key of ['q','location','skill','arrangement','sort']) {
  const value=form.get(key); if(typeof value==='string') data[key]=value
 }
 const query=parseJobQuery(data)
 const path=jobsHref(query,1)
 redirect(form.get('locale')==='hi'?path.replace(/^\/jobs/,'/hi/jobs'):path)
}
