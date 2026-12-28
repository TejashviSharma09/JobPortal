import { createContext } from 'react'

export type Role = 'candidate' | 'recruiter' | 'admin'

export type Session =
  | { status: 'anonymous' }
  | { status: 'loading' }
  | { status: 'unavailable' }
  | { status: 'unverified' }
  | {
      status: 'authenticated'
      roles: readonly Role[]
      user?: { id: number; name: string; email: string }
    }

// Never derive permissions from browser storage or URLs.
export const anonymousSession: Session = { status: 'anonymous' }
export const SessionContext = createContext<Session>(anonymousSession)
