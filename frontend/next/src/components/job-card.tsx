import Link from 'next/link'
import type { PublicJob } from '@/lib/contracts'

export function jobLocation(job: PublicJob) {
  return [job.location.city, job.location.region, job.location.country_code].filter(Boolean).join(', ')
    || job.location.legacy_label || 'Location not specified'
}

export function JobCard({ job }: { job: PublicJob }) {
  return (
    <article className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
      <h2 className="text-lg font-bold">
        <Link href={'/jobs/' + job.id} className="text-blue-800 hover:underline">{job.title}</Link>
      </h2>
      <p className="mt-1 text-sm text-slate-700">{job.company?.name ?? 'Company not specified'} · {jobLocation(job)}</p>
      <div className="mt-3 flex flex-wrap gap-2 text-xs text-slate-700">
        {[job.category.name, job.work_arrangement, job.employment_type].filter(Boolean).map((label, index) =>
          <span key={index} className="rounded-full bg-slate-100 px-3 py-1 capitalize">{label?.replaceAll('_', ' ')}</span>,
        )}
      </div>
    </article>
  )
}
