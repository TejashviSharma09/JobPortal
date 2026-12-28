import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { useParams, Link } from 'react-router'
import { get } from '@/lib/api/client'
import { companySchema } from '@/lib/api/contracts'
import { QueryState } from '@/components/QueryState'
import { bladeUrl } from '@/lib/env'
export function CompanyPage() {
  const { t } = useTranslation()

  const id = useParams().companyId ?? ''
  const result = useQuery({
    queryKey: ['company', id],
    queryFn: ({ signal }) =>
      get('/api/v1/spa/companies/' + encodeURIComponent(id), companySchema, signal),
    enabled: /^[1-9]\d*$/.test(id),
  })
  if (!/^[1-9]\d*$/.test(id)) return <p>{t('Company not found.')}</p>
  return (
    <div className="space-y-4">
      <Link to="/jobs" className="underline">
        {t('Jobs')}
      </Link>
      <QueryState
        pending={result.isPending}
        error={result.error}
        retry={() => void result.refetch()}
      />
      {result.data && (
        <>
          <h1 className="text-3xl font-bold">{result.data.data.name}</h1>
          <p className="whitespace-pre-wrap">{result.data.data.description}</p>
          <a className="underline" href={bladeUrl('/companies/' + id + '/google-reviews')}>
            {t('Google reviews (when configured)')}
          </a>
        </>
      )}
    </div>
  )
}
