import type { LoaderFunctionArgs } from 'react-router'
import { exampleJobs } from '../fixtures'

export function jobDetailLoader({ params }: LoaderFunctionArgs) {
  const id = params.jobId
  if (!id || !/^[1-9]\d*$/.test(id) || !Number.isSafeInteger(Number(id))) {
    throw new Response(null, { status: 404 })
  }
  const job = exampleJobs.find((item) => item.id === Number(id))
  if (!job) throw new Response(null, { status: 404 })
  return job
}
