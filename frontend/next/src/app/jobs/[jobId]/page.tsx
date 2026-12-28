import { jobPosting, publicMetadata, safeJsonLd } from '@/lib/seo'
import { JobActions } from '@/components/client-islands'
import type { Metadata } from 'next'
import Link from 'next/link'
import { notFound } from 'next/navigation'
import { jobLocation } from '@/components/job-card'
import { publicId } from '@/lib/job-query'
import { getJob } from '@/lib/jobs.server'

export const dynamic = 'force-dynamic'
type Props = { params: Promise<{ jobId: string }> }

async function jobFor(params: Props['params']) {
  const id = publicId((await params).jobId)
  if (id === null) notFound()
  const job = await getJob(id)
  if (!job) notFound()
  return job
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const job = await jobFor(params)
  return publicMetadata('/jobs/'+job.id,job.title,job.description ?? undefined)
}

export default async function JobPage({ params }: Props) {
  const job = await jobFor(params)
  const structured = jobPosting(job)
  return (
    <article className="space-y-6">
      {structured && <script type="application/ld+json" dangerouslySetInnerHTML={{__html:safeJsonLd(structured)}} />}
      <Link href="/jobs" className="text-sm font-semibold text-blue-800">← Back to jobs</Link>
      <div className="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
        <h1 className="text-3xl font-bold">{job.title}</h1>
        <p className="text-slate-700">
          {job.company ? <Link className="text-blue-800 underline" href={'/companies/' + job.company.id}>{job.company.name}</Link> : 'Company not specified'}
          {' · '}{jobLocation(job)}
        </p>
        <p className="capitalize text-sm text-slate-600">{[job.work_arrangement, job.employment_type].filter(Boolean).join(' · ').replaceAll('_', ' ')}</p>
        <JobActions jobId={job.id} />
      </div>
      <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-6">
        <h2 className="text-xl font-bold">Job description</h2>
        <p className="whitespace-pre-wrap leading-7 text-slate-700">{job.description || 'No description provided.'}</p>
        {job.skills.length > 0 && <><h2 className="text-xl font-bold">Required skills</h2><ul className="flex flex-wrap gap-2">{job.skills.map((skill) => <li key={skill.id} className="rounded-full bg-slate-100 px-3 py-1 text-sm">{skill.name}</li>)}</ul></>}
      </section>
    </article>
  )
}
