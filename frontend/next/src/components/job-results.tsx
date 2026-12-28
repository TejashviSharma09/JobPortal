import Link from 'next/link'
import { Suspense } from 'react'
import { JobCard } from '@/components/job-card'
import { jobsHref, parseJobQuery, type SearchParams } from '@/lib/job-query'
import { listJobs } from '@/lib/jobs.server'
const inputClass = 'mt-1 block w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm'
export async function JobResults({searchParams, locale='en'}: {searchParams: Promise<SearchParams>,locale?: 'hi'|'en'}) {
  const query = parseJobQuery(await searchParams)
  const hi = locale==='hi'
  const tr=(en:string,hindi:string)=>hi?hindi:en
  const base=hi?'/hi/jobs':'/jobs'
  return (
    <section className="space-y-5" lang={locale}>
      <h1 className="text-3xl font-bold tracking-tight">{tr('Explore jobs','नौकरियाँ खोजें')}</h1><Link className="underline" href={hi?'/jobs':'/hi/jobs'}>{hi?'English':'हिन्दी'}</Link>
      <form action={base} method="get" className="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 sm:grid-cols-2 lg:grid-cols-3">
        <label className="text-sm font-medium">{tr('Search jobs','नौकरी खोजें')}
          <input className={inputClass} type="search" name="q" maxLength={200} defaultValue={query.q} placeholder="Job title or keyword" />
        </label>
        <label className="text-sm font-medium">{tr('Location','स्थान')}
          <input className={inputClass} name="location" maxLength={100} defaultValue={query.location} />
        </label>
        <label className="text-sm font-medium">{tr('Skill','कौशल')}
          <input className={inputClass} name="skill" maxLength={100} defaultValue={query.skill} />
        </label>
        <label className="text-sm font-medium">{tr('Work arrangement','कार्य व्यवस्था')}
          <select className={inputClass} name="arrangement" defaultValue={query.arrangement}>
            <option value="">All arrangements</option><option value="remote">Remote</option>
            <option value="hybrid">Hybrid</option><option value="onsite">On-site</option>
          </select>
        </label>
        <label className="text-sm font-medium">{tr('Sort by','क्रम')}
          <select className={inputClass} name="sort" defaultValue={query.sort}>
            <option value="newest">Newest</option><option value="oldest">Oldest</option><option value="title">Title</option>
          </select>
        </label>
        <div className="flex flex-wrap items-end gap-3">
          <button className="rounded-md bg-blue-700 px-4 py-2 text-sm font-semibold text-white">{tr('Search','खोजें')}</button>
          <Link href={base} className="rounded-md px-3 py-2 text-sm font-medium text-blue-800">{tr('Reset','रीसेट')}</Link>
        </div>
      </form>
      <Suspense key={JSON.stringify(query)} fallback={<p role="status">{tr('Loading jobs…','नौकरियाँ लोड हो रही हैं…')}</p>}>
        <Results query={query} locale={locale} />
      </Suspense>
    </section>
  )
}

async function Results({query,locale}: {query: ReturnType<typeof parseJobQuery>,locale:'en'|'hi'}) {
 const {data:jobs,meta}=await listJobs(query)
 const tr=(en:string,hindi:string)=>locale==='hi'?hindi:en
 const href=(page:number)=>jobsHref(query,page).replace(/^\/jobs/,locale==='hi'?'/hi/jobs':'/jobs')
 return <>
      <p className="text-sm text-slate-600">{meta.total} {meta.total === 1 ? 'job' : 'jobs'} found</p>
      <div className="grid gap-3" aria-label="Job results">
        {jobs.map((job) => <JobCard key={job.id} job={job} />)}
        {jobs.length === 0 && <p className="rounded-xl border border-slate-200 bg-white p-5 text-slate-600">{tr('No matching jobs.','कोई नौकरी नहीं मिली।')}</p>}
      </div>
      <nav aria-label="Pagination" className="flex flex-wrap items-center justify-between gap-3">
        {query.page > 1 ? <Link href={href(query.page - 1)} className="rounded border border-slate-300 bg-white px-3 py-2 text-sm font-medium">{tr('Previous','पिछला')}</Link> : <span />}
        <span className="text-sm text-slate-600">Page {meta.current_page} of {meta.last_page}</span>
        {query.page < Math.min(meta.last_page, 10000) ? <Link href={href(query.page + 1)} className="rounded border border-slate-300 bg-white px-3 py-2 text-sm font-medium">{tr('Next','अगला')}</Link> : <span />}
      </nav>
 </>
}
