import { useEffect, useState } from 'react'
import { SemanticJobsPanel } from '@/features/ai/SemanticJobsPanel'
import { useSearchParams, Link } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Pagination, QueryState } from '@/components/QueryState'
import { paths } from '@/app/router/paths'
import { listJobs, jobLocation } from '../api/jobs'
import { useUi } from '@/app/store/ui'

export function JobExplorerPage() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const query = params.get('q') ?? ''
  const [debounced, setDebounced] = useState(query)
  useEffect(() => {
    const timer = setTimeout(() => setDebounced(query), 300)
    return () => clearTimeout(timer)
  }, [query])
  const rawPage = Number(params.get('page') ?? 1)
  const page = Number.isSafeInteger(rawPage) && rawPage >= 1 && rawPage <= 2147483647 ? rawPage : 1
  const arrangement = params.get('arrangement') ?? ''
  const sort = params.get('sort') ?? 'newest'
  const location = params.get('location') ?? ''
  const skill = params.get('skill') ?? ''
  const options = {
    search: debounced.trim() || undefined,
    work_arrangement: ['onsite', 'hybrid', 'remote'].includes(arrangement)
      ? arrangement
      : undefined,
    sort: ['newest', 'oldest', 'title'].includes(sort) ? sort : 'newest',
    location: location || undefined,
    skill_name: skill || undefined,
    page,
    per_page: 15,
  }
  const jobs = useQuery({
    queryKey: ['jobs', options],
    queryFn: ({ signal }) => listJobs(options, signal),
  })
  const compact = useUi((s) => s.compact)
  const toggle = useUi((s) => s.toggle)
  function update(key: string, value: string, replace = false) {
    setParams(
      (prev) => {
        const next = new URLSearchParams(prev)
        if (value) next.set(key, value)
        else next.delete(key)
        if (key !== 'page') next.delete('page')
        return next
      },
      { replace },
    )
  }
  return (
    <div className="space-y-5">
      <h1 className="text-3xl font-bold">{t('explore')}</h1>
      <Card>
        <CardContent className="grid gap-3 sm:grid-cols-2">
          <label>
            {t('Search jobs')}
            <Input
              type="search"
              maxLength={200}
              value={query}
              onChange={(e) => update('q', e.target.value, true)}
              placeholder={t('Title or keyword')}
            />
          </label>
          <label>
            {t('Location')}
            <Input
              maxLength={100}
              value={location}
              onChange={(e) => update('location', e.target.value, true)}
            />
          </label>
          <label>
            {t('Skill')}
            <Input
              maxLength={100}
              value={skill}
              onChange={(e) => update('skill', e.target.value, true)}
            />
          </label>
          <label>
            {t('Work arrangement')}
            <select
              className="w-full rounded border p-2"
              value={arrangement}
              onChange={(e) => update('arrangement', e.target.value)}
            >
              <option value="">{t('All')}</option>
              <option value="remote">{t('Remote')}</option>
              <option value="hybrid">{t('Hybrid')}</option>
              <option value="onsite">{t('On-site')}</option>
            </select>
          </label>
          <label>
            {t('Sort')}
            <select
              className="w-full rounded border p-2"
              value={sort}
              onChange={(e) => update('sort', e.target.value)}
            >
              <option value="newest">{t('Newest')}</option>
              <option value="oldest">{t('Oldest')}</option>
              <option value="title">{t('Title')}</option>
            </select>
          </label>
          <div className="flex gap-2 items-end">
            <Button variant="outline" onClick={() => setParams({})}>
              {t('Reset filters')}
            </Button>
            <Button variant="outline" aria-pressed={compact} onClick={toggle}>
              {t('Compact view')}
            </Button>
          </div>
        </CardContent>
      </Card>
      {import.meta.env.VITE_AIENGINE_VECTORS_ENABLED === 'true' && <SemanticJobsPanel />}
      <QueryState pending={jobs.isPending} error={jobs.error} retry={() => void jobs.refetch()} />
      {jobs.data && (
        <>
          <p role="status">
            {jobs.data.meta.total}
            {t('matching jobs')}
          </p>
          <section
            aria-label={t('Job results')}
            className={compact ? 'grid gap-2' : 'grid gap-4 sm:grid-cols-2 lg:grid-cols-3'}
          >
            {jobs.data.data.map((job) => (
              <article key={job.id}>
                <Card>
                  <CardContent className="space-y-2">
                    <h2 className="text-lg font-semibold">
                      <Link
                        className="hover:underline"
                        to={{ pathname: paths.job(job.id), search: params.toString() }}
                      >
                        {job.title}
                      </Link>
                    </h2>
                    <p>{job.company?.name ?? 'Company not listed'}</p>
                    <p className="text-muted-foreground text-sm">
                      {jobLocation(job)} · {job.work_arrangement ?? 'Not specified'}
                    </p>
                  </CardContent>
                </Card>
              </article>
            ))}
            {jobs.data.data.length === 0 && <p>{t('No matching jobs.')}</p>}
          </section>
          <Pagination
            page={jobs.data.meta.current_page}
            last={jobs.data.meta.last_page}
            onPage={(p) => update('page', String(p))}
          />
        </>
      )}
    </div>
  )
}
