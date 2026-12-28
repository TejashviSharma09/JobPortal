'use client'

import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useEffect, useRef, type ReactNode } from 'react'
import { useDispatch } from 'react-redux'
import { clearSelection } from '@/app/store/store'
import { ApiError, get } from '@/lib/api/client'
import { sessionSchema } from '@/lib/api/contracts'
import { SessionContext, type Session } from './session'

export function SessionProvider({ children }: { children: ReactNode }) {
  const result = useQuery({
    queryKey: ['session'],
    queryFn: async ({ signal }): Promise<Session> => {
      try {
        const { data } = await get('/api/v1/spa/session', sessionSchema, signal)
        return { status: 'authenticated', roles: data.roles, user: data }
      } catch (error) {
        if (error instanceof ApiError && error.status === 401) return { status: 'anonymous' }
        if (error instanceof ApiError && error.status === 403) return { status: 'unverified' }
        throw error
      }
    },
    staleTime: 0,
    refetchInterval: 60000,
  })
  const session: Session = result.isError
    ? { status: 'unavailable' }
    : (result.data ?? { status: 'loading' })
  const qc = useQueryClient()
  const dispatch = useDispatch()
  const userId = session.status === 'authenticated' ? session.user?.id : undefined
  const previous = useRef(userId)
  useEffect(() => {
    if (previous.current !== userId) {
      const old = previous.current
      previous.current = userId
      if (old !== undefined) {
        void qc.cancelQueries({ queryKey: ['private', old] })
        qc.removeQueries({ queryKey: ['private', old] })
        dispatch(clearSelection())
      }
    }
  }, [userId, qc, dispatch])
  return <SessionContext.Provider value={session}>{children}</SessionContext.Provider>
}
