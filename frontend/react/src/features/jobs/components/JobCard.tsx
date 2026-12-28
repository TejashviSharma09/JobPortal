import { Bookmark, MapPin } from 'lucide-react'
import { Link, useLocation } from 'react-router'
import { paths } from '@/app/router/paths'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardFooter } from '@/components/ui/card'
import type { JobCardModel } from '../types'

interface Props {
  job: JobCardModel
  saved: boolean
  onToggleSave: (id: number) => void
}

export function JobCard({ job, saved, onToggleSave }: Props) {
  const { search } = useLocation()
  return (
    <article className="min-w-0">
      <Card className="h-full gap-4 transition-shadow hover:shadow-md">
        <CardContent className="flex flex-1 flex-col items-start gap-3">
          <Badge variant="secondary">{job.arrangement}</Badge>
          <div>
            <h2 className="text-lg font-semibold tracking-tight">
              <Link
                to={{ pathname: paths.job(job.id), search }}
                className="hover:text-primary hover:underline"
              >
                {job.title}
              </Link>
            </h2>
            <p className="mt-1 text-sm text-muted-foreground">{job.company}</p>
          </div>
          <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
            <MapPin aria-hidden="true" className="size-4" /> {job.location}
          </p>
        </CardContent>
        <CardFooter className="border-t pt-4">
          <Button
            type="button"
            variant={saved ? 'secondary' : 'outline'}
            className="w-full"
            aria-label={
              saved
                ? `Remove ${job.title} from sample saved jobs`
                : `Save ${job.title} in this demo`
            }
            aria-pressed={saved}
            onClick={() => onToggleSave(job.id)}
          >
            <Bookmark aria-hidden="true" className={saved ? 'fill-current' : undefined} />
            {saved ? 'Saved' : 'Save job'}
          </Button>
        </CardFooter>
      </Card>
    </article>
  )
}
