import { Button } from './ui/button'
import { errorText } from '@/lib/api/client'
export function QueryState({
  pending,
  error,
  retry,
}: {
  pending: boolean
  error: unknown
  retry: () => void
}) {
  if (pending) return <p role="status">Loading…</p>
  if (error)
    return (
      <div role="alert" className="space-y-2">
        <p>{errorText(error)}</p>
        <Button type="button" variant="outline" onClick={retry}>
          Retry
        </Button>
      </div>
    )
  return null
}
export function Pagination({
  page,
  last,
  onPage,
}: {
  page: number
  last: number
  onPage: (page: number) => void
}) {
  return (
    <nav aria-label="Pagination" className="flex items-center gap-3">
      <Button variant="outline" disabled={page <= 1} onClick={() => onPage(page - 1)}>
        Previous
      </Button>
      <span>
        Page {page} of {last}
      </span>
      <Button variant="outline" disabled={page >= last} onClick={() => onPage(page + 1)}>
        Next
      </Button>
    </nav>
  )
}
