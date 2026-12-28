import { isRouteErrorResponse, Link, useRouteError } from 'react-router'
import { paths } from './paths'

export function NotFoundPage() {
  return (
    <section className="space-y-3">
      <h1 className="text-2xl font-bold">Page not found</h1>
      <p>The requested page does not exist.</p>
      <Link to={paths.jobs} className="text-primary underline">
        Browse jobs
      </Link>
    </section>
  )
}

export function RouteErrorBoundary() {
  const error = useRouteError()
  if (isRouteErrorResponse(error) && error.status === 404) return <NotFoundPage />
  // Never render raw errors, stack traces or server-provided details.
  return (
    <section className="mx-auto max-w-6xl space-y-3 p-5" role="alert">
      <h1 className="text-2xl font-bold">Something went wrong</h1>
      <p>The page could not be loaded. Please try again.</p>
      <Link to={paths.jobs} className="text-primary underline">
        Browse jobs
      </Link>
    </section>
  )
}

export function RouteLoading() {
  return (
    <p role="status" className="p-5 text-muted-foreground">
      Loading JobPortal…
    </p>
  )
}
