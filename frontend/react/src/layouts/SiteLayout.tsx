import { BriefcaseBusiness } from 'lucide-react'
import { Link, NavLink, Outlet, useNavigation } from 'react-router'
import { appName } from '@/lib/env'
import { cn } from '@/lib/utils'
import { paths } from '@/app/router/paths'

const links = [
  { to: paths.jobs, label: 'Jobs' },
  { to: paths.candidate, label: 'Candidate' },
  { to: paths.recruiter, label: 'Recruiter' },
  { to: paths.admin, label: 'Admin' },
  { to: paths.login, label: 'Sign in' },
]

export function SiteLayout() {
  const navigation = useNavigation()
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
          <nav aria-label="Main navigation" className="flex flex-wrap items-center gap-1">
            {links.map(({ to, label }) => (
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
                {label}
              </NavLink>
            ))}
          </nav>
        </div>
      </header>
      <main
        className="mx-auto max-w-6xl px-5 py-8 sm:px-8 sm:py-12"
        aria-busy={navigation.state !== 'idle'}
      >
        {navigation.state !== 'idle' && (
          <p role="status" className="mb-3 text-sm text-muted-foreground">
            Loading page…
          </p>
        )}
        <Outlet />
      </main>
    </>
  )
}
