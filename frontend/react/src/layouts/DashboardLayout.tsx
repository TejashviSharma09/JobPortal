import { useTranslation } from 'react-i18next'
import { Link, Outlet } from 'react-router'
import { paths } from '@/app/router/paths'

export function DashboardLayout() {
  const { t } = useTranslation()

  return (
    <div className="grid gap-6 md:grid-cols-[180px_1fr]">
      <aside className="rounded-xl border bg-card p-4">
        <nav aria-label={t('Dashboard navigation')}>
          <Link to={paths.jobs} className="text-sm font-medium text-primary underline">
            {t('Back to jobs')}
          </Link>
        </nav>
      </aside>
      <section aria-label={t('Dashboard content')}>
        <Outlet />
      </section>
    </div>
  )
}
