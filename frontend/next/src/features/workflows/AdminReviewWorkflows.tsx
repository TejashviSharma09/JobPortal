'use client'

import { Link, useParams } from '@/lib/navigation'
import { z } from 'zod'
import { envelope, paginated } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { QueryState } from '@/components/QueryState'
import { ActionForm, Feedback, Paged, Panel } from './shared'
import { id, options, text, useWorkflow, useWorkflowAction } from './api'
import { InterviewPanel } from './CandidateWorkflows'
import { useTranslation } from 'react-i18next'
const companies = paginated(z.object({ id, name: z.string(), verified: z.boolean(), revision: id }))
const jobs = paginated(
  z.object({ id, title: z.string(), blocked: z.boolean(), revision: id, archived: z.boolean() }),
)
const reports = paginated(z.object({ id, title: text, reason: z.string(), status: z.string() }))
const audit = paginated(
  z.object({ id, action: text, company_id: id.nullable(), occurred_at: text }),
)
export function AdminModerationPage() {
  const { section } = useParams()
  const a = useWorkflowAction()
  const { t } = useTranslation()
  return (
    <div className="space-y-4">
      <Link className="underline" to="/admin">
        {t('Back to dashboard')}
      </Link>
      {section === 'companies' && (
        <Panel title="Company verification">
          <Paged
            path="/admin/companies"
            schema={companies}
            render={(r) => (
              <>
                <p>
                  {r.name} · {t(r.verified ? 'Verified' : 'Unverified')}
                </p>
                <Button
                  disabled={a.isPending}
                  onClick={() => {
                    if (confirm(t('Change company verification?')))
                      a.mutate({
                        method: 'patch',
                        path: '/admin/companies/' + r.id + '/verification',
                        data: { verified: !r.verified, revision: r.revision },
                      })
                  }}
                >
                  {t(r.verified ? 'Revoke verification' : 'Verify company')}
                </Button>
              </>
            )}
          />
        </Panel>
      )}
      {section === 'jobs' && (
        <Panel title="Job moderation">
          <Paged
            path="/admin/jobs"
            schema={jobs}
            render={(r) => (
              <>
                <p>
                  {r.title} · {t(r.blocked ? 'Held' : 'Clear')}
                </p>
                <ActionForm
                  fields={[{ name: 'reason', label: 'Reason', required: true, max: 500 }]}
                  label={r.blocked ? 'Release hold' : 'Hold job'}
                  busy={a.isPending}
                  submit={(data) =>
                    a.mutate({
                      method: 'patch',
                      path: '/admin/jobs/' + r.id + '/hold',
                      data: { ...data, blocked: !r.blocked, revision: r.revision },
                    })
                  }
                />
              </>
            )}
          />
        </Panel>
      )}
      {section === 'reports' && (
        <Panel title="Reports">
          <Paged
            path="/admin/reports"
            schema={reports}
            render={(r) => (
              <>
                <p>
                  {r.title} · {t(r.reason)} · {t(r.status)}
                </p>
                {r.status === 'open' && (
                  <ActionForm
                    fields={[
                      {
                        name: 'status',
                        label: 'Decision',
                        options: options(['resolved', 'dismissed']),
                        value: 'resolved',
                        required: true,
                      },
                      { name: 'resolution', label: 'Resolution', required: true, max: 500 },
                    ]}
                    label="Save decision"
                    busy={a.isPending}
                    submit={(data) =>
                      a.mutate({ method: 'patch', path: '/admin/reports/' + r.id, data })
                    }
                  />
                )}
              </>
            )}
          />
        </Panel>
      )}
      {section === 'audit' && (
        <Panel title="Audit">
          <Paged
            path="/admin/audit"
            schema={audit}
            render={(r) => (
              <p>
                {r.action} · {r.company_id ?? '—'} · {r.occurred_at}
              </p>
            )}
          />
        </Panel>
      )}
      <Feedback action={a} />
    </div>
  )
}
const evaluation = z.object({
  technical_score: z.number(),
  experience_score: z.number(),
  communication_score: z.number(),
  recommendation: z.string(),
  summary: text,
  revision: z.number(),
})
const review = envelope(
  z.object({
    can_review: z.boolean(),
    notes: z.array(z.object({ id, body: z.string(), author: text })),
    evaluation: evaluation.nullable(),
  }),
)
export function ApplicationReviewPage() {
  const { applicationId } = useParams()
  const path = '/applications/' + applicationId
  const q = useWorkflow(path + '/review', review)
  const a = useWorkflowAction()
  const { t } = useTranslation()
  const e = q.data?.data.evaluation
  return (
    <div className="space-y-4">
      <Link to="/recruiter" className="underline">
        {t('Back to dashboard')}
      </Link>
      <Panel title="Recruitment review">
        <QueryState pending={q.isLoading} error={q.error} retry={() => void q.refetch()} />
        {q.data && (
          <>
            <a className="underline" href={'/api/v1/spa' + path + '/cv'}>
              {t('Download CV')}
            </a>
            {q.data.data.notes.map((n) => (
              <p key={n.id}>
                {n.author}: {n.body}
              </p>
            ))}
            {q.data.data.can_review && (
              <>
                <ActionForm
                  fields={[
                    {
                      name: 'body',
                      label: 'Recruiter note',
                      type: 'textarea',
                      required: true,
                      max: 2000,
                    },
                  ]}
                  label="Add note"
                  busy={a.isPending}
                  submit={(data) => a.mutate({ method: 'post', path: path + '/notes', data })}
                />
                <ActionForm
                  key={e?.revision ?? 0}
                  fields={[
                    {
                      name: 'technical_score',
                      label: 'Technical score',
                      type: 'number',
                      min: 1,
                      max: 5,
                      value: e?.technical_score ?? 3,
                      required: true,
                    },
                    {
                      name: 'experience_score',
                      label: 'Experience score',
                      type: 'number',
                      min: 1,
                      max: 5,
                      value: e?.experience_score ?? 3,
                      required: true,
                    },
                    {
                      name: 'communication_score',
                      label: 'Communication score',
                      type: 'number',
                      min: 1,
                      max: 5,
                      value: e?.communication_score ?? 3,
                      required: true,
                    },
                    {
                      name: 'recommendation',
                      label: 'Recommendation',
                      options: options(['advance', 'hold', 'reject']),
                      value: e?.recommendation ?? 'hold',
                      required: true,
                    },
                    {
                      name: 'summary',
                      label: 'Summary',
                      type: 'textarea',
                      value: e?.summary,
                      max: 2000,
                    },
                  ]}
                  label="Save evaluation"
                  busy={a.isPending}
                  submit={(data) =>
                    a.mutate({
                      method: 'put',
                      path: path + '/evaluation',
                      data: { ...data, revision: e?.revision ?? 0 },
                    })
                  }
                />
              </>
            )}
          </>
        )}
        <Feedback action={a} />
      </Panel>
      <InterviewPanel applicationId={applicationId ?? ''} manage />
    </div>
  )
}
