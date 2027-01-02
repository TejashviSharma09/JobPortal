import { useState } from 'react'
import { AIDraftPanel } from '@/features/ai/AIDraftPanel'
import { Link, useParams, useSearchParams } from 'react-router'
import { z } from 'zod'
import { envelope, paginated } from '@/lib/api/client'
import { QueryState } from '@/components/QueryState'
import { Button } from '@/components/ui/button'
import { ActionForm, Feedback, Paged, Panel } from './shared'
import { id, named, options, text, useWorkflow, useWorkflowAction } from './api'
import { useTranslation } from 'react-i18next'

const catalogSchema = envelope(
  z.object({ categories: z.array(z.string()), skills: z.array(named), locations: z.array(named) }),
)
const jobSchema = envelope(
  z.object({
    id,
    company_id: id,
    title: z.string(),
    description: text,
    location: text,
    location_id: id.nullable(),
    salary: z.number().nullable(),
    structured_salary: z.boolean(),
    category: text,
    experience: text,
    work_arrangement: text,
    employment_type: text,
    skills: z.array(named),
    status: z.string(),
    review_version: text,
    archived: z.boolean(),
    can_edit: z.boolean(),
    can_publish: z.boolean(),
    can_archive: z.boolean(),
    can_restore: z.boolean(),
    can_duplicate: z.boolean(),
    can_submit: z.boolean(),
  }),
)
type Job = z.infer<typeof jobSchema>['data']
function JobForm({
  job,
  companyId,
  catalog,
}: {
  job?: Job
  companyId: number
  catalog: z.infer<typeof catalogSchema>['data']
}) {
  const action = useWorkflowAction()
  const { t } = useTranslation()
  const [skills, setSkills] = useState(job?.skills.map((s) => s.id) ?? [])
  const allSkills = [
    ...new Map([...catalog.skills, ...(job?.skills ?? [])].map((s) => [s.id, s])).values(),
  ]
  const locations = [
    ...new Map(
      [
        ...catalog.locations,
        ...(job?.location_id
          ? [{ id: job.location_id, name: job.location ?? String(job.location_id) }]
          : []),
      ].map((l) => [l.id, l]),
    ).values(),
  ]
  const path = '/jobs' + (job ? '/' + job.id : '')
  return (
    <Panel title={job ? 'Edit job' : 'Create job'}>
      {import.meta.env.VITE_AIENGINE_ENABLED === 'true' && <AIDraftPanel companyId={companyId} initialTitle={job?.title} />}
      <label>
        {t('Skills')}
        <select
          className="w-full border rounded p-2"
          multiple
          value={skills.map(String)}
          onChange={(e) =>
            setSkills(Array.from(e.target.selectedOptions, (o) => Number(o.value)).slice(0, 20))
          }
        >
          {allSkills.map((s) => (
            <option key={s.id} value={s.id}>
              {s.name}
            </option>
          ))}
        </select>
      </label>
      {job?.structured_salary && <p>{t('Structured compensation is preserved on edit.')}</p>}
      <ActionForm
        fields={[
          { name: 'title', label: 'Title', value: job?.title, required: true, max: 255 },
          {
            name: 'description',
            label: 'Description',
            type: 'textarea',
            value: job?.description,
            required: true,
            max: 10000,
          },
          { name: 'location', label: 'Location', value: job?.location, max: 255 },
          {
            name: 'location_id',
            label: 'Structured location',
            value: job?.location_id,
            options: locations.map((l) => ({ value: String(l.id), label: l.name })),
          },
          {
            name: 'salary',
            label: 'Salary',
            type: 'number',
            value: job?.salary,
            required: true,
            min: 5000,
            max: 4294967295,
            readonly: job?.structured_salary,
          },
          {
            name: 'category',
            label: 'Category',
            options: options(catalog.categories),
            value: job?.category ?? catalog.categories[0],
            required: true,
          },
          {
            name: 'experience',
            label: 'Experience',
            options: options(['entry', 'intermediate', 'senior']),
            value: job?.experience ?? 'entry',
            required: true,
          },
          {
            name: 'work_arrangement',
            label: 'Work arrangement',
            options: options(['onsite', 'hybrid', 'remote']),
            value: job?.work_arrangement,
          },
          {
            name: 'employment_type',
            label: 'Employment type',
            options: options(['full_time', 'part_time', 'contract', 'internship']),
            value: job?.employment_type,
          },
          ...(!job
            ? [
                { name: 'currency', label: 'Currency', value: '', max: 3 },
                {
                  name: 'salary_period',
                  label: 'Salary period',
                  options: options(['hourly', 'monthly', 'annually']),
                },
              ]
            : []),
        ]}
        label="Save job"
        busy={action.isPending}
        submit={(values) =>
          action.mutate({
            method: job ? 'patch' : 'post',
            path,
            data: { ...values, company_id: companyId, skills_present: true, skills },
          })
        }
      />
      <Feedback action={action} />
    </Panel>
  )
}
export function RecruiterJobPage() {
  const { jobId } = useParams()
  const [params] = useSearchParams()
  const creating = !jobId
  const companyId = Number(params.get('company'))
  const catalog = useWorkflow('/catalog', catalogSchema)
  const q = useWorkflow('/jobs/' + jobId + '/manage', jobSchema, 1, !creating)
  const job = q.data?.data
  const action = useWorkflowAction()
  const { t } = useTranslation()
  const run = (path: string, method: 'patch' | 'post' | 'delete' = 'patch', data?: unknown) =>
    action.mutate({ method, path: '/jobs/' + jobId + path, data })
  return (
    <div className="space-y-4">
      <Link className="underline" to="/recruiter">
        {t('Back to dashboard')}
      </Link>
      <QueryState
        pending={catalog.isLoading || q.isLoading}
        error={catalog.error || q.error}
        retry={() => {
          void catalog.refetch()
          if (!creating) void q.refetch()
        }}
      />
      {catalog.data && creating && Number.isSafeInteger(companyId) && companyId > 0 && (
        <JobForm companyId={companyId} catalog={catalog.data.data} />
      )}
      {catalog.data && job && job.can_edit && (
        <JobForm key={job.id} job={job} companyId={job.company_id} catalog={catalog.data.data} />
      )}
      {job && (
        <Panel title="Job lifecycle">
          <p>
            {job.title} · {t(job.status)}
          </p>
          {job.can_publish && ['draft', 'pending_approval', 'rejected'].includes(job.status) && (
            <ActionForm
              fields={[
                { name: 'expires_at', label: 'Expiry (UTC)', type: 'datetime-local' },
                {
                  name: 'scheduled_publish_at',
                  label: 'Scheduled publication (UTC)',
                  type: 'datetime-local',
                },
              ]}
              label="Publish or schedule"
              busy={action.isPending}
              submit={(data) =>
                run('/publish', 'patch', { ...data, review_version: job.review_version })
              }
            />
          )}
          {job.can_publish && job.status === 'pending_approval' && (
            <ActionForm
              fields={[{ name: 'reason', label: 'Reason', required: true, max: 500 }]}
              label="Reject review"
              busy={action.isPending}
              submit={(data) =>
                run('/reject', 'patch', { ...data, review_version: job.review_version })
              }
            />
          )}
          {job.can_submit && ['pending_approval', 'scheduled'].includes(job.status) && (
            <Button
              disabled={action.isPending}
              onClick={() =>
                run('/cancel-review', 'patch', {
                  expected_status: job.status,
                  review_version: job.review_version,
                })
              }
            >
              {t('Cancel review')}
            </Button>
          )}
          {job.can_duplicate && (
            <Button disabled={action.isPending} onClick={() => run('/duplicate', 'post')}>
              {t('Duplicate')}
            </Button>
          )}
          {job.can_archive && (
            <Button
              variant="outline"
              disabled={action.isPending}
              onClick={() => {
                if (confirm(t('Archive this job?'))) run('', 'delete')
              }}
            >
              {t('Archive')}
            </Button>
          )}
          {job.can_restore && (
            <Button disabled={action.isPending} onClick={() => run('/restore')}>
              {t('Restore')}
            </Button>
          )}
          <Feedback action={action} />
        </Panel>
      )}
    </div>
  )
}
const companySchema = envelope(z.object({ id, name: z.string(), website: text, description: text }))
const memberSchema = paginated(
  z.object({
    id,
    name: text,
    email: text,
    role: z.string(),
    status: z.string(),
    can_manage: z.boolean(),
    can_assign_admin: z.boolean(),
  }),
)
const inviteSchema = paginated(
  z.object({ id, email: z.string(), role: z.string(), pending: z.boolean() }),
)
export function CompanyManagePage() {
  const { companyId } = useParams()
  const path = '/companies/' + companyId
  const data = useWorkflow(path + '/manage', companySchema)
  const a = useWorkflowAction()
  const { t } = useTranslation()
  return (
    <div className="space-y-4">
      <Link to="/recruiter" className="underline">
        {t('Back to dashboard')}
      </Link>
      <Panel title="Company profile">
        <QueryState pending={data.isLoading} error={data.error} retry={() => void data.refetch()} />
        {data.data && (
          <ActionForm
            fields={[
              { name: 'name', label: 'Name', value: data.data.data.name, required: true },
              { name: 'website', label: 'Website', value: data.data.data.website },
              {
                name: 'description',
                label: 'Description',
                type: 'textarea',
                value: data.data.data.description,
              },
            ]}
            label="Save company"
            submit={(v) => a.mutate({ method: 'patch', path: path + '/manage', data: v })}
            busy={a.isPending}
          />
        )}
      </Panel>
      <Panel title="Recruiters">
        <ActionForm
          fields={[
            { name: 'email', label: 'Email', type: 'email', required: true },
            {
              name: 'role',
              label: 'Role',
              options: options(['recruiter', 'viewer', 'admin']),
              value: 'recruiter',
              required: true,
            },
          ]}
          label="Provision member"
          busy={a.isPending}
          submit={(data) => a.mutate({ method: 'post', path: path + '/members', data })}
        />
        <Paged
          path={path + '/members'}
          schema={memberSchema}
          render={(m) => (
            <>
              <p>
                {m.name} · {m.email} · {t(m.role)} · {t(m.status)}
              </p>
              {m.can_manage && (
                <ActionForm
                  key={m.role + m.status}
                  fields={[
                    {
                      name: 'role',
                      label: 'Role',
                      value: m.role,
                      options: options(
                        m.can_assign_admin
                          ? ['admin', 'recruiter', 'viewer']
                          : ['recruiter', 'viewer'],
                      ),
                      required: true,
                    },
                    {
                      name: 'status',
                      label: 'Status',
                      value: m.status,
                      options: options(['active', 'suspended']),
                      required: true,
                    },
                  ]}
                  label="Update member"
                  busy={a.isPending}
                  submit={(data) =>
                    a.mutate({ method: 'patch', path: path + '/members/' + m.id, data })
                  }
                />
              )}
            </>
          )}
        />
      </Panel>
      <Panel title="Invitations">
        <ActionForm
          fields={[
            { name: 'email', label: 'Email', type: 'email', required: true },
            {
              name: 'role',
              label: 'Role',
              options: options(['recruiter', 'viewer', 'admin']),
              value: 'recruiter',
              required: true,
            },
          ]}
          label="Send invitation"
          busy={a.isPending}
          submit={(data) => a.mutate({ method: 'post', path: path + '/invitations', data })}
        />
        <Paged
          path={path + '/invitations'}
          schema={inviteSchema}
          render={(r) => (
            <>
              <p>
                {r.email} · {t(r.role)}
              </p>
              {r.pending && (
                <Button
                  variant="outline"
                  disabled={a.isPending}
                  onClick={() =>
                    a.mutate({ method: 'delete', path: path + '/invitations/' + r.id })
                  }
                >
                  {t('Revoke')}
                </Button>
              )}
            </>
          )}
        />
      </Panel>
      <Feedback action={a} />
    </div>
  )
}
