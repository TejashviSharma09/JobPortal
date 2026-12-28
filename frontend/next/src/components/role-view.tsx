'use client'
import { useContext, type ReactNode } from 'react'
import Link from 'next/link'
import { SessionContext, type Role } from '@/features/auth/session'
export function RoleView({role,children}: {role:Role,children:ReactNode}) {
 const session=useContext(SessionContext)
 if(session.status==='loading') return <p role="status">Checking session…</p>
 if(session.status==='unavailable') return <p role="alert">Session unavailable. Reload to try again.</p>
 if(session.status==='anonymous') return <Link href={'/login?returnTo='+encodeURIComponent('/'+role)}>Sign in again</Link>
 if(session.status==='unverified') return <Link href="/verify-email">Verify your email</Link>
 if(!session.roles.includes(role)) return <p role="alert">Access denied.</p>
 return children
}
