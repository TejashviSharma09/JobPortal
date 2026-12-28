import type { JobCardModel, JobFilter } from './types.ts'

export function filterJobs(
  jobs: readonly JobCardModel[],
  query: string,
  filter: JobFilter,
): JobCardModel[] {
  const term = query.trim().toLowerCase()
  return jobs.filter(
    (job) =>
      (filter === 'All' || job.arrangement === filter) &&
      [job.title, job.company, job.location].some((value) => value.toLowerCase().includes(term)),
  )
}
