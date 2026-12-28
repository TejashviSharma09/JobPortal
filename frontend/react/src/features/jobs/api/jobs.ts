import { get } from '@/lib/api/client'
import { jobsSchema, jobDetailSchema, type ApiJob } from '@/lib/api/contracts'
export function listJobs(
  params: Record<string, string | number | undefined>,
  signal?: AbortSignal,
) {
  return get('/api/v1/jobs', jobsSchema, signal, params)
}
export function detailJob(id: number, signal?: AbortSignal) {
  return get('/api/v1/jobs/' + id, jobDetailSchema, signal)
}
export function jobLocation(job: ApiJob) {
  return (
    [job.location.city, job.location.region, job.location.country_code]
      .filter(Boolean)
      .join(', ') ||
    job.location.legacy_label ||
    'Location not specified'
  )
}
