import type { LoaderFunctionArgs } from 'react-router'
import { ApiError } from '@/lib/api/client'
import { detailJob } from '../api/jobs'
export async function jobDetailLoader({ params, request }: LoaderFunctionArgs) {
  const id = params.jobId
  if (!id || !/^([1-9][0-9]*)$/.test(id) || !Number.isSafeInteger(Number(id)))
    throw new Response(null, { status: 404 })
  try {
    return (await detailJob(Number(id), request.signal)).data
  } catch (error) {
    if (error instanceof ApiError && error.status === 404) throw new Response(null, { status: 404 })
    throw error
  }
}
