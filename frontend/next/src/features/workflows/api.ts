import { useContext } from 'react'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { z } from 'zod'
import { SessionContext } from '@/features/auth/session'
import { get, write } from '@/lib/api/client'
export const prefix = '/api/v1/spa'
export const id = z.number().int().positive()
export const text = z.string().nullable()
export const named = z.object({ id, name: z.string() })
export function useWorkflow<T>(path: string, schema: z.ZodType<T>, page = 1, enabled = true) {
  const session = useContext(SessionContext)
  const userId = session.status === 'authenticated' ? session.user?.id : undefined
  return useQuery({
    queryKey: ['private', userId, prefix + path, page],
    queryFn: ({ signal }) => get(prefix + path, schema, signal, { page }),
    enabled: !!userId && enabled,
  })
}
export type Action = { method: 'post' | 'patch' | 'put' | 'delete'; path: string; data?: unknown }
export function useWorkflowAction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (a: Action) => write(a.method, prefix + a.path, a.data),
    onSuccess: async () => {
      await qc.invalidateQueries({ queryKey: ['private'] })
      await qc.invalidateQueries({ queryKey: ['session'] })
    },
  })
}
export const options = (items: string[]) =>
  items.map((value) => ({ value, label: value.replaceAll('_', ' ') }))
