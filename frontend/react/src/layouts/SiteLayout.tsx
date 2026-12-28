import { useContext, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQueryClient } from '@tanstack/react-query'
import { SessionContext } from '@/features/auth/session'
import { write, errorText } from '@/lib/api/client'
import { clearSelection, store } from '@/app/store/store'
import { Button } from '@/components/ui/button'
import { BriefcaseBusiness } from 'lucide-react'
import { Link, NavLink, Outlet, useNavigation } from 'react-router'
import { appName } from '@/lib/env'
import { cn } from '@/lib/utils'
import { paths } from '@/app/router/paths'

const links = [
  { to: paths.jobs, label: 'jobs' },
  { to: paths.candidate, label: 'candidate' },
  { to: paths.recruiter, label: 'recruiter' },
  { to: paths.admin, label: 'admin' },
  { to: paths.login, label: 'login' },
]

export function SiteLayout() {
  const navigation = useNavigation()
  const { t, i18n } = useTranslation()
  const session = useContext(SessionContext)
  const qc = useQueryClient()
  const [logoutError, setLogoutError] = useState('')
  const [busy, setBusy] = useState(false)
  const [localeError, setLocaleError] = useState('')
  async function logout() {
    setBusy(true)
    try {
      await write('delete', '/spa-auth/logout')
      await qc.cancelQueries()
      qc.clear()
      store.dispatch(clearSelection())
      window.location.assign('/jobs')
    } catch (error) {
      setLogoutError(errorText(error))
    } finally {
      setBusy(false)
    }
  }
  return (
    <>
      <header className="border-b bg-card">
        <div className="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-4 px-5 py-4 sm:px-8">
          <Link
            to={paths.jobs}
            className="flex items-center gap-2.5 text-lg font-bold tracking-tight"
          >
            <BriefcaseBusiness aria-hidden="true" className="size-5 text-primary" />
            {appName}
          </Link>
          <nav aria-label={t('Main navigation')} className="flex flex-wrap items-center gap-1">
            {links
              .filter(({ label }) => label !== 'login' || session.status !== 'authenticated')
              .map(({ to, label }) => (
                <NavLink
                  key={to}
                  to={to}
                  className={({ isActive }) =>
                    cn(
                      'rounded-md px-3 py-2 text-sm font-medium hover:bg-accent',
                      isActive ? 'bg-accent text-primary' : 'text-muted-foreground',
                    )
                  }
                >
                  {t(label)}
                </NavLink>
              ))}
            <label className="text-sm">
              {t('language')}{' '}
              <select
                aria-label={t('language')}
                value={i18n.language}
                onChange={(e) => {
                  void i18n.changeLanguage(e.target.value)
                  document.documentElement.lang = e.target.value
                  localStorage.setItem('jobportal:locale', e.target.value)
                  setLocaleError('')
                  void write('post', '/spa-auth/locale', {
                    locale: e.target.value,
                    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
                  }).catch(() => setLocaleError('Language preference could not be synced.'))
                }}
              >
                <option value="en">{t('English')}</option>
                <option value="hi">हिन्दी</option>
              </select>
            </label>
            {(session.status === 'authenticated' || session.status === 'unverified') && (
              <Button disabled={busy} variant="outline" onClick={() => void logout()}>
                {t('Sign out')}
              </Button>
            )}
          </nav>
          {logoutError && <p role="alert">{t(logoutError)}</p>}
          {localeError && <p role="alert">{t(localeError)}</p>}
        </div>
      </header>
      <main
        className="mx-auto max-w-6xl px-5 py-8 sm:px-8 sm:py-12"
        aria-busy={navigation.state !== 'idle'}
      >
        {navigation.state !== 'idle' && (
          <p role="status" className="mb-3 text-sm text-muted-foreground">
            {t('Loading page…')}
          </p>
        )}
        <Outlet />
      </main>
    </>
  )
}
