import { useState } from 'react'
import { ChoiceGroup } from './components/ChoiceGroup'
import { exampleJobs } from './features/jobs/fixtures'
import { filterJobs } from './features/jobs/filterJobs'
import { JobCard } from './features/jobs/JobCard'
import type { JobFilter } from './features/jobs/types'
import { useSavedJobs } from './features/jobs/useSavedJobs'

const choices = ['All', 'Remote', 'Hybrid', 'On-site'] as const

export function App() {
  const [query, setQuery] = useState('')
  const [filter, setFilter] = useState<JobFilter>('All')
  const saved = useSavedJobs()
  const visible = filterJobs(exampleJobs, query, filter)

  return (
    <main className="shell">
      <header>
        <p className="brand">JobPortal</p>
        <h1>Explore jobs</h1>
        <p>React development demo. These sample listings are not live vacancies. Saved jobs reset on reload.</p>
      </header>
      <section className="filters" aria-label="Filter sample jobs">
        <label htmlFor="job-search">Search jobs</label>
        <input id="job-search" type="search" value={query} placeholder="Title, company or location" onChange={event => setQuery(event.target.value)} />
        <ChoiceGroup<JobFilter> label="Work arrangement" choices={choices} value={filter} onChange={setFilter} />
        <button type="button" onClick={() => { setQuery(''); setFilter('All') }}>Reset filters</button>
      </section>
      <p role="status">{visible.length} matching jobs · {saved.ids.length} saved</p>
      <section aria-label="Sample job results" className="results">
        {visible.length === 0 && <p>No matching jobs. Try a different search.</p>}
        {visible.map(job => <JobCard key={job.id} job={job} saved={saved.ids.includes(job.id)} onToggleSave={saved.toggle} />)}
      </section>
    </main>
  )
}
