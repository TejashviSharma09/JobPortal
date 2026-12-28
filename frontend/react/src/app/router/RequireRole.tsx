import { useContext } from 'react'
import { Link, Navigate, Outlet, useLocation } from 'react-router'
import { bladeUrl } from '@/lib/env'
import { paths } from './paths'
import { SessionContext, type Role } from '@/features/auth/session'

export function RequireRole({ role }: { role: Role }) {
  const session = useContext(SessionContext)
  const location = useLocation()

  if (session.status === 'loading') return <p role="status">Checking session…</p>
  if (session.status === 'unavailable') {
    return (
      <section>
        <h1 className="text-2xl font-bold">Session unavailable</h1>
        <p role="alert">Unable to verify your session. Please try again later.</p>
      </section>
    )
  }
  if (session.status === 'unverified')
    return (
      <section>
        <h1 className="text-2xl font-bold">Verify your email</h1>
        <p>Use the Blade account page to verify your address.</p>
        <a className="text-primary underline" href={bladeUrl('/email/verify')}>
          Verification page
        </a>
      </section>
    )
  if (session.status === 'anonymous') {
    return (
      <Navigate
        replace
        to={paths.login}
        state={{ returnTo: location.pathname + location.search + location.hash }}
      />
    )
  }
  if (!session.roles.includes(role)) {
    return (
      <section className="space-y-3">
        <h1 className="text-2xl font-bold">Access denied</h1>
        <p>You do not have permission to view this dashboard.</p>
        <Link to={paths.jobs} className="text-primary underline">
          Browse jobs
        </Link>
      </section>
    )
  }
  return <Outlet />
}

export function CandidateGuard() {
  return <RequireRole role="candidate" />
}
export function RecruiterGuard() {
  return <RequireRole role="recruiter" />
}
export function AdminGuard() {
  return <RequireRole role="admin" />
}
