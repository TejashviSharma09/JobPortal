import { ApiError } from '@/lib/api/client'
import type { ApiJob } from '@/lib/api/contracts'
const common = {
  company: { id: 1, name: 'Example Company' },
  location: { city: 'Jaipur', region: null, country_code: 'IN', legacy_label: null },
  category: { name: null },
  employment_type: 'full_time',
}
const jobs: ApiJob[] = [
  { ...common, id: 1, title: 'Backend Engineer', work_arrangement: 'hybrid' },
  { ...common, id: 2, title: 'React Developer', work_arrangement: 'remote' },
]
export async function listJobs(params: Record<string, string | number | undefined>) {
  const data = jobs.filter(
    (j) =>
      (!params.search || j.title.toLowerCase().includes(String(params.search).toLowerCase())) &&
      (!params.work_arrangement || j.work_arrangement === params.work_arrangement),
  )
  return { data, meta: { total: data.length, current_page: 1, last_page: 1 } }
}
export async function detailJob(id: number) {
  const job = jobs.find((j) => j.id === id)
  if (!job) throw new ApiError(404)
  return { data: { ...job, description: 'Job description', skills: [] } }
}
export const jobLocation = (job: ApiJob) => job.location.city ?? ''
