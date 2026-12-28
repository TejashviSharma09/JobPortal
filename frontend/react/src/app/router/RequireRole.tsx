import { useTranslation } from 'react-i18next'
import { useContext } from 'react'
import { Link, Navigate, Outlet, useLocation } from 'react-router'
import { VerifyEmailPage } from '@/features/auth/pages/NativeAuthPages'
import { paths } from './paths'
import { SessionContext, type Role } from '@/features/auth/session'

export function RequireRole({ role }: { role: Role }) {
  const { t } = useTranslation()

  const session = useContext(SessionContext)
  const location = useLocation()

  if (session.status === 'loading') return <p role="status">{t('Checking session…')}</p>
  if (session.status === 'unavailable') {
    return (
      <section>
        <h1 className="text-2xl font-bold">{t('Session unavailable')}</h1>
        <p role="alert">{t('Unable to verify your session. Please try again later.')}</p>
      </section>
    )
  }
  if (session.status === 'unverified') return <VerifyEmailPage />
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
        <h1 className="text-2xl font-bold">{t('Access denied')}</h1>
        <p>{t('You do not have permission to view this dashboard.')}</p>
        <Link to={paths.jobs} className="text-primary underline">
          {t('Browse jobs')}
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
