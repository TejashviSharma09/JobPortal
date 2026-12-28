import 'server-only'
import { cache } from 'react'
import { companySchema, jobDetailSchema, jobsSchema } from './contracts'
import { apiJobQuery, type JobQuery } from './job-query'
import { createPublicClient, LaravelReadError } from './public-client'
import { parseOrigin } from './origin'

const client = () => createPublicClient(process.env.LARAVEL_API_ORIGIN ?? 'http://localhost:8000')
export const listJobs = (query: JobQuery) => client()('/api/v1/jobs', jobsSchema, apiJobQuery(query))

export const getJob = cache(async (id: number) => {
  try {
    return (await client()('/api/v1/jobs/' + id, jobDetailSchema)).data
  } catch (err) {
    if (err instanceof LaravelReadError && err.status === 404) return null
    throw err
  }
})
export const getCompany = cache(async (id: number) => {
  try {
    return (await client()('/api/v1/spa/companies/' + id, companySchema)).data
  } catch (err) {
    if (err instanceof LaravelReadError && err.status === 404) return null
    throw err
  }
})

export function reactJobLink(id: number): string {
  const origin = parseOrigin(process.env.REACT_FRONTEND_ORIGIN ?? 'http://localhost:5173')
  return new URL('/jobs/' + id, origin).toString()
}
