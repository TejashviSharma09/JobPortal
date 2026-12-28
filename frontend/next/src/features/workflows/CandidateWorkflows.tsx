'use client'

import { useState } from 'react'
import { Link, useParams } from '@/lib/navigation'
import { z } from 'zod'
import { envelope, paginated } from '@/lib/api/client'
import { QueryState } from '@/components/QueryState'
import { Button } from '@/components/ui/button'
import { ActionForm, Feedback, Paged, Panel } from './shared'
import { id, named, text, useWorkflow, useWorkflowAction } from './api'
import { useTranslation } from 'react-i18next'
const entry = z.object({
  id,
  first: z.string(),
  second: z.string(),
  started_on: z.string(),
  ended_on: text,
})
const historySchema = envelope(
  z.object({
    education: z.array(entry),
    work: z.array(entry),
    skills: z.array(named),
    location_id: id.nullable(),
    location_name: text,
    recommendations_enabled: z.boolean(),
  }),
)
const catalog = envelope(z.object({ skills: z.array(named), locations: z.array(named) }))
const savedSchema = paginated(
  z.object({
    id,
    name: z.string(),
    filters: z.record(z.string(), z.unknown()),
    alerts_enabled: z.boolean(),
    revision: id,
  }),
)
const historyList = paginated(z.object({ id, from: text, to: z.string(), occurred_at: text }))
const recommendSchema = paginated(z.object({ id, title: z.string(), match_count: z.number() }))
const invites = paginated(z.object({ id, company: text, role: z.string() }))
function Skills({
  data,
  choices,
}: {
  data: z.infer<typeof historySchema>['data']
  choices: z.infer<typeof catalog>['data']
}) {
  const [skills, setSkills] = useState(data.skills.map((s) => s.id))
  const action = useWorkflowAction()
  const { t } = useTranslation()
  const locations = [
    ...new Map(
      [
        ...choices.locations,
        ...(data.location_id
          ? [{ id: data.location_id, name: data.location_name ?? String(data.location_id) }]
          : []),
      ].map((l) => [l.id, l]),
    ).values(),
  ]
  const all = [...new Map([...choices.skills, ...data.skills].map((s) => [s.id, s])).values()]
  return (
    <Panel title="Skills and location">
      <label>
        {t('Skills')}
        <select
          className="w-full border rounded p-2"
          multiple
          value={skills.map(String)}
          onChange={(e) =>
            setSkills(Array.from(e.target.selectedOptions, (o) => Number(o.value)).slice(0, 50))
          }
        >
          {all.map((s) => (
            <option key={s.id} value={s.id}>
              {s.name}
            </option>
          ))}
        </select>
      </label>
      <ActionForm
        fields={[
          {
            name: 'location_id',
            label: 'Location',
            value: data.location_id,
            options: locations.map((l) => ({ value: String(l.id), label: l.name })),
          },
        ]}
        label="Save profile"
        busy={action.isPending}
        submit={(v) =>
          action.mutate({
            method: 'patch',
            path: '/profile',
            data: {
              location_id: v.location_id ? Number(v.location_id) : null,
              skills_present: true,
              skills,
            },
          })
        }
      />
      <Feedback action={action} />
    </Panel>
  )
}
export function CandidateDetailsPage() {
  const q = useWorkflow('/candidate/history', historySchema)
  const choices = useWorkflow('/catalog', catalog)
  const action = useWorkflowAction()
  const { t } = useTranslation()
  const data = q.data?.data
  return (
    <div className="space-y-4">
      <Link to="/candidate" className="underline">
        {t('Back to dashboard')}
      </Link>
      <QueryState
        pending={q.isLoading || choices.isLoading}
        error={q.error || choices.error}
        retry={() => {
          void q.refetch()
          void choices.refetch()
        }}
      />
      {data && choices.data && <Skills data={data} choices={choices.data.data} />}
      {data &&
        (['education', 'work'] as const).map((kind) => {
          const first = kind === 'education' ? 'institution' : 'employer',
            second = kind === 'education' ? 'qualification' : 'title'
          const fields = (r?: z.infer<typeof entry>) => [
            { name: first, label: first, value: r?.first, required: true },
            { name: second, label: second, value: r?.second, required: true },
            {
              name: 'started_on',
              label: 'Start date',
              type: 'date' as const,
              value: r?.started_on,
              required: true,
            },
            { name: 'ended_on', label: 'End date', type: 'date' as const, value: r?.ended_on },
          ]
          return (
            <Panel title={kind === 'education' ? 'Education' : 'Work experience'} key={kind}>
              {data[kind].map((r) => (
                <div key={r.id} className="border-b pb-3 space-y-2">
                  <ActionForm
                    fields={fields(r)}
                    label="Update"
                    busy={action.isPending}
                    submit={(data) =>
                      action.mutate({
                        method: 'patch',
                        path: '/candidate-history/' + kind + '/' + r.id,
                        data,
                      })
                    }
                  />
                  <Button
                    variant="outline"
                    disabled={action.isPending}
                    onClick={() => {
                      if (confirm(t('Remove this entry?')))
                        action.mutate({
                          method: 'delete',
                          path: '/candidate-history/' + kind + '/' + r.id,
                        })
                    }}
                  >
                    {t('Remove')}
                  </Button>
                </div>
              ))}
              <ActionForm
                fields={fields()}
                label="Add entry"
                busy={action.isPending}
                submit={(data) =>
                  action.mutate({ method: 'post', path: '/candidate-history/' + kind, data })
                }
              />
            </Panel>
          )
        })}
      <Panel title="Recommendations">
        {data && (
          <Button
            disabled={action.isPending}
            onClick={() =>
              action.mutate({
                method: 'patch',
                path: '/recommendations',
                data: { enabled: !data.recommendations_enabled },
              })
            }
          >
            {t(data.recommendations_enabled ? 'Disable recommendations' : 'Enable recommendations')}
          </Button>
        )}
        <Paged
          path="/recommendations"
          schema={recommendSchema}
          render={(r) => (
            <Link to={'/jobs/' + r.id} className="underline">
              {r.title} · {r.match_count}
            </Link>
          )}
        />
      </Panel>
      <Panel title="Saved searches">
        <ActionForm
          fields={[
            { name: 'name', label: 'Name', required: true, max: 100 },
            { name: 'search', label: 'Search jobs', required: true, max: 200 },
            { name: 'alerts_enabled', label: 'Email alerts', type: 'checkbox' },
          ]}
          label="Save search"
          busy={action.isPending}
          submit={(data) => action.mutate({ method: 'post', path: '/saved-searches', data })}
        />
        <Paged
          path="/saved-searches"
          schema={savedSchema}
          render={(r) => (
            <>
              <Link
                className="underline"
                to={
                  '/jobs?' +
                  new URLSearchParams(
                    typeof r.filters.search === 'string' ? { q: r.filters.search } : {},
                  )
                }
              >
                {r.name}
              </Link>
              <ActionForm
                key={r.revision}
                fields={[
                  { name: 'name', label: 'Name', value: r.name, required: true },
                  {
                    name: 'alerts_enabled',
                    label: 'Email alerts',
                    type: 'checkbox',
                    value: r.alerts_enabled,
                  },
                ]}
                label="Update search"
                busy={action.isPending}
                submit={(v) =>
                  action.mutate({
                    method: 'patch',
                    path: '/saved-searches/' + r.id,
                    data: { ...v, revision: r.revision },
                  })
                }
              />
              <Button
                variant="outline"
                disabled={action.isPending}
                onClick={() => action.mutate({ method: 'delete', path: '/saved-searches/' + r.id })}
              >
                {t('Remove')}
              </Button>
            </>
          )}
        />
      </Panel>
      <Panel title="Company invitations">
        <Paged
          path="/invitations"
          schema={invites}
          render={(r) => (
            <>
              <p>
                {r.company} · {t(r.role)}
              </p>
              <Button
                disabled={action.isPending}
                onClick={() =>
                  action.mutate({ method: 'post', path: '/invitations/' + r.id + '/accept' })
                }
              >
                {t('Accept')}
              </Button>
            </>
          )}
        />
      </Panel>
      <Feedback action={action} />
    </div>
  )
}
export function ApplicationHistoryPage() {
  const { applicationId } = useParams()
  const { t, i18n } = useTranslation()
  return (
    <div className="space-y-4">
      <Link to="/candidate" className="underline">
        {t('Back to dashboard')}
      </Link>
      <Panel title="Application history">
        <Paged
          path={'/applications/' + applicationId + '/history'}
          schema={historyList}
          render={(r) => (
            <p>
              {r.from ? t(r.from) : '—'} → {t(r.to)} ·{' '}
              {r.occurred_at ? new Date(r.occurred_at).toLocaleString(i18n.language) : ''}
            </p>
          )}
        />
      </Panel>
      <InterviewPanel applicationId={applicationId ?? ''} />
    </div>
  )
}
const interviews = paginated(
  z.object({
    id,
    status: z.string(),
    starts_at: text,
    ends_at: text,
    timezone: z.string(),
    location: text,
    revision: id,
  }),
).extend({ can_manage: z.boolean() })
export function InterviewPanel({
  applicationId,
  manage = false,
}: {
  applicationId: string
  manage?: boolean
}) {
  const path = '/applications/' + applicationId + '/interviews'
  const [page, setPage] = useState(1)
  const q = useWorkflow(path, interviews, page)
  const a = useWorkflowAction()
  const { t, i18n } = useTranslation()
  const fields = [
    {
      name: 'starts_at',
      label: 'Start (ISO with offset, e.g. 2027-01-02T10:00+05:30)',
      required: true,
    },
    {
      name: 'timezone',
      label: 'Time zone',
      value: Intl.DateTimeFormat().resolvedOptions().timeZone,
      required: true,
    },
    {
      name: 'duration',
      label: 'Duration (minutes)',
      type: 'number' as const,
      value: 30,
      min: 15,
      max: 180,
      required: true,
    },
    { name: 'location', label: 'Location or meeting link', required: true },
  ]
  return (
    <Panel title="Interviews">
      <QueryState pending={q.isLoading} error={q.error} retry={() => void q.refetch()} />
      {q.data?.data.map((r) => (
        <div className="space-y-3 border-b pb-3" key={r.id}>
          <p>
            {r.starts_at
              ? new Date(r.starts_at).toLocaleString(i18n.language, { timeZone: r.timezone })
              : ''}{' '}
            · {t(r.status)} · {r.location}
          </p>
          {manage && q.data?.can_manage && r.status === 'scheduled' && (
            <>
              <ActionForm
                fields={fields}
                label="Reschedule"
                busy={a.isPending}
                submit={(data) =>
                  a.mutate({
                    method: 'patch',
                    path: path + '/' + r.id,
                    data: { ...data, revision: r.revision },
                  })
                }
              />
              <ActionForm
                fields={[{ name: 'reason', label: 'Reason', required: true }]}
                label="Cancel interview"
                busy={a.isPending}
                submit={(data) =>
                  a.mutate({
                    method: 'patch',
                    path: path + '/' + r.id + '/cancel',
                    data: { ...data, revision: r.revision },
                  })
                }
              />
              <ActionForm
                fields={[
                  {
                    name: 'rating',
                    label: 'Rating',
                    type: 'number',
                    min: 1,
                    max: 5,
                    value: 3,
                    required: true,
                  },
                  { name: 'feedback', label: 'Feedback', type: 'textarea', required: true },
                ]}
                label="Complete interview"
                busy={a.isPending}
                submit={(data) =>
                  a.mutate({
                    method: 'patch',
                    path: path + '/' + r.id + '/complete',
                    data: { ...data, revision: r.revision },
                  })
                }
              />
            </>
          )}
        </div>
      ))}
      {q.data && (
        <div className="flex gap-2">
          <Button disabled={page === 1} onClick={() => setPage(page - 1)}>
            {t('Previous')}
          </Button>
          <Button disabled={page >= q.data.meta.last_page} onClick={() => setPage(page + 1)}>
            {t('Next')}
          </Button>
        </div>
      )}
      {manage && q.data?.can_manage && (
        <ActionForm
          fields={fields}
          label="Schedule interview"
          busy={a.isPending}
          submit={(data) => a.mutate({ method: 'post', path, data })}
        />
      )}
      <Feedback action={a} />
    </Panel>
  )
}
