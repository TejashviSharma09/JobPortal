import axios from 'axios'
import { z } from 'zod'

export class ApiError extends Error {
  constructor(
    public status: number,
    public fields: Record<string, string[]> = {},
  ) {
    super(
      status === 401
        ? 'Please sign in.'
        : status === 403
          ? 'Access denied or verification required.'
          : status === 419
            ? 'Session expired. Please try again.'
            : status === 422
              ? 'Please check the form.'
              : status === 409
                ? 'The record changed or already exists. Refresh and try again.'
                : status === 423
                  ? 'Please confirm your password in Blade first.'
                  : status === 429
                    ? 'Too many requests. Please wait.'
                    : 'Request failed. Please try again.',
    )
  }
}

export const api = axios.create({
  baseURL: '/',
  timeout: 15000,
  withCredentials: true,
  withXSRFToken: true,
  headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
})
const fieldErrors = z.record(z.string(), z.array(z.string()))
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (axios.isCancel(error)) return Promise.reject(error)
    if (!axios.isAxiosError(error)) return Promise.reject(new ApiError(0))
    const data = error.response?.data
    const parsed = fieldErrors.safeParse(data?.error?.details ?? data?.errors)
    return Promise.reject(
      new ApiError(error.response?.status ?? 0, parsed.success ? parsed.data : {}),
    )
  },
)
export async function get<T>(
  path: string,
  schema: z.ZodType<T>,
  signal?: AbortSignal,
  params?: Record<string, string | number | undefined>,
): Promise<T> {
  const response = await api.get(path, { signal, params })
  const result = schema.safeParse(response.data)
  if (!result.success) throw new ApiError(502)
  return result.data
}
export async function write(
  method: 'post' | 'patch' | 'delete',
  path: string,
  data?: unknown,
  headers?: Record<string, string>,
) {
  // No automatic replay of mutations. The save endpoint takes an idempotency key.
  await api.get('/sanctum/csrf-cookie')
  const response = await api.request({ method, url: path, data, headers })
  if (response.status !== 204 && typeof response.data !== 'object') throw new ApiError(502)
  return response.data as unknown
}
export const envelope = <T extends z.ZodType>(schema: T) => z.object({ data: schema })
export const meta = z.object({
  current_page: z.number().int(),
  last_page: z.number().int(),
  total: z.number().int(),
})
export const paginated = <T extends z.ZodType>(item: T) => z.object({ data: z.array(item), meta })
export function errorText(error: unknown) {
  return error instanceof ApiError ? error.message : 'Something went wrong.'
}
