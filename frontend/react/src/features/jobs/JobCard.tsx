import { Card } from '../../components/Card'
import type { JobCardModel } from './types'

interface Props {
  job: JobCardModel
  saved: boolean
  onToggleSave: (id: number) => void
}

export function JobCard({ job, saved, onToggleSave }: Props) {
  return (
    <Card>
      <span className="badge">{job.arrangement}</span>
      <h2>{job.title}</h2>
      <p>{job.company} · {job.location}</p>
      <button type="button" aria-label={saved ? `Remove ${job.title} from sample saved jobs` : `Save ${job.title} in this demo`} aria-pressed={saved} onClick={() => onToggleSave(job.id)}>
        {saved ? 'Saved' : 'Save job'}
      </button>
    </Card>
  )
}
