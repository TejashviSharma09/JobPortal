import { useSearchParams } from 'react-router'
import { Search } from 'lucide-react'
import { ChoiceGroup } from '@/components/ChoiceGroup'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { JobCard } from '../components/JobCard'
import { exampleJobs } from '../fixtures'
import { filterJobs } from '../filterJobs'
import { useJobDemoState } from '../hooks/useJobDemoState'
import type { JobFilter } from '../types'

const choices = ['All', 'Remote', 'Hybrid', 'On-site'] as const

export function JobExplorerPage() {
  const [params, setParams] = useSearchParams()
  const query = params.get('q') ?? ''
  const arrangement = params.get('arrangement')
  const filter: JobFilter = choices.find((choice) => choice === arrangement) ?? 'All'
  const saved = useJobDemoState()

  function setQuery(value: string) {
    setParams(
      (previous) => {
        const next = new URLSearchParams(previous)
        if (value) next.set('q', value)
        else next.delete('q')
        return next
      },
      { replace: true },
    )
  }

  function setFilter(value: JobFilter) {
    setParams((previous) => {
      const next = new URLSearchParams(previous)
      if (value === 'All') next.delete('arrangement')
      else next.set('arrangement', value)
      return next
    })
  }
  const visible = filterJobs(exampleJobs, query, filter)

  function resetFilters() {
    setParams((previous) => {
      const next = new URLSearchParams(previous)
      next.delete('q')
      next.delete('arrangement')
      return next
    })
  }

  return (
    <>
      <h1 className="text-3xl font-bold tracking-tight sm:text-4xl">Explore jobs</h1>
      <p className="mt-2 max-w-xl text-sm leading-relaxed text-muted-foreground">
        Sample listings only, not live vacancies. Saved jobs are temporary and reset when you leave
        the jobs area or reload.
      </p>
      <Card className="mt-6">
        <CardContent>
          <section aria-label="Filter sample jobs" className="grid gap-5">
            <div className="space-y-2">
              <label htmlFor="job-search" className="text-sm font-medium">
                Search jobs
              </label>
              <div className="relative">
                <Search
                  aria-hidden="true"
                  className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                />
                <Input
                  id="job-search"
                  type="search"
                  className="h-11 pl-9"
                  value={query}
                  placeholder="Title, company or location"
                  onChange={(event) => setQuery(event.target.value)}
                />
              </div>
            </div>
            <div className="flex flex-wrap items-end justify-between gap-3">
              <ChoiceGroup<JobFilter>
                label="Work arrangement"
                choices={choices}
                value={filter}
                onChange={setFilter}
              />
              <Button type="button" variant="ghost" onClick={resetFilters}>
                Reset filters
              </Button>
            </div>
          </section>
        </CardContent>
      </Card>
      <p role="status" className="my-5 text-sm text-muted-foreground">
        {visible.length} matching jobs · {saved.ids.length} saved
      </p>
      <section aria-label="Sample job results" className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {visible.length === 0 && (
          <div className="col-span-full rounded-xl border border-dashed bg-card p-8 text-center">
            <p className="font-medium">No matching jobs.</p>
            <p className="mt-1 text-sm text-muted-foreground">
              Try a different search or reset your filters.
            </p>
            <Button className="mt-4" type="button" variant="outline" onClick={resetFilters}>
              Show all jobs
            </Button>
          </div>
        )}
        {visible.map((job) => (
          <JobCard
            key={job.id}
            job={job}
            saved={saved.ids.includes(job.id)}
            onToggleSave={saved.toggle}
          />
        ))}
      </section>
    </>
  )
}
