import { useTranslation } from 'react-i18next'
import { isRouteErrorResponse, Link, useRouteError } from 'react-router'
import { paths } from './paths'

export function NotFoundPage() {
  const { t } = useTranslation()

  return (
    <section className="space-y-3">
      <h1 className="text-2xl font-bold">{t('Page not found')}</h1>
      <p>{t('The requested page does not exist.')}</p>
      <Link to={paths.jobs} className="text-primary underline">
        {t('Browse jobs')}
      </Link>
    </section>
  )
}

export function RouteErrorBoundary() {
  const { t } = useTranslation()

  const error = useRouteError()
  if (isRouteErrorResponse(error) && error.status === 404) return <NotFoundPage />
  // Never render raw errors, stack traces or server-provided details.
  return (
    <section className="mx-auto max-w-6xl space-y-3 p-5" role="alert">
      <h1 className="text-2xl font-bold">{t('Something went wrong')}</h1>
      <p>{t('The page could not be loaded. Please try again.')}</p>
      <Link to={paths.jobs} className="text-primary underline">
        {t('Browse jobs')}
      </Link>
    </section>
  )
}

export function RouteLoading() {
  const { t } = useTranslation()

  return (
    <p role="status" className="p-5 text-muted-foreground">
      {t('Loading JobPortal…')}
    </p>
  )
}
