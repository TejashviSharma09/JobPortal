import { createContext } from 'react'

export type Role = 'candidate' | 'recruiter' | 'admin'

export type Session =
  | { status: 'anonymous' }
  | { status: 'loading' }
  | { status: 'unavailable' }
  | { status: 'authenticated'; roles: readonly Role[] }

// Task 3 has no session transport. Fail closed until Task 5 replaces this
// with a verified Laravel session adapter. Never derive roles from storage/URLs.
export const anonymousSession: Session = { status: 'anonymous' }
export const SessionContext = createContext<Session>(anonymousSession)
