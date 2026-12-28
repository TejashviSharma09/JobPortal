import { Link, useLoaderData, useLocation } from 'react-router'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { paths } from '@/app/router/paths'
import type { jobDetailLoader } from './jobDetailLoader'
import { useJobDemoState } from '../hooks/useJobDemoState'

export function JobDetailPage() {
  const job = useLoaderData<typeof jobDetailLoader>()
  const { search } = useLocation()
  const saved = useJobDemoState()
  const isSaved = saved.ids.includes(job.id)
  return (
    <div className="space-y-5">
      <Link
        to={{ pathname: paths.jobs, search }}
        className="text-sm font-medium text-primary underline"
      >
        Back to job listings
      </Link>
      <Card>
        <CardContent className="space-y-4">
          <Badge variant="secondary">{job.arrangement}</Badge>
          <h1 className="text-3xl font-bold tracking-tight">{job.title}</h1>
          <p className="text-muted-foreground">
            {job.company} · {job.location}
          </p>
          <p className="text-sm text-muted-foreground">
            Sample listing only; applications and live details are not available yet.
          </p>
          <Button type="button" aria-pressed={isSaved} onClick={() => saved.toggle(job.id)}>
            {isSaved ? 'Remove saved job' : 'Save job'}
          </Button>
        </CardContent>
      </Card>
    </div>
  )
}
