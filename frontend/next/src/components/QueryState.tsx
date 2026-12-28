'use client'

import { useTranslation } from 'react-i18next'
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
  const { t } = useTranslation()

  if (pending) return <p role="status">{t('Loading…')}</p>
  if (error)
    return (
      <div role="alert" className="space-y-2">
        <p>{t(errorText(error))}</p>
        <Button type="button" variant="outline" onClick={retry}>
          {t('Retry')}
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
  const { t } = useTranslation()

  return (
    <nav aria-label={t('Pagination')} className="flex items-center gap-3">
      <Button variant="outline" disabled={page <= 1} onClick={() => onPage(page - 1)}>
        {t('Previous')}
      </Button>
      <span>
        {t('Page')} {page}
        {t('of')} {last}
      </span>
      <Button variant="outline" disabled={page >= last} onClick={() => onPage(page + 1)}>
        {t('Next')}
      </Button>
    </nav>
  )
}
