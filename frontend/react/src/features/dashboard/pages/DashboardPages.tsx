import { lazy, Suspense, useContext, useState } from 'react'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useDispatch, useSelector } from 'react-redux'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Link } from 'react-router'
import { SessionContext } from '@/features/auth/session'
import { get, write, errorText } from '@/lib/api/client'
import {
  profileSchema,
  resumesSchema,
  savedSchema,
  applicationsSchema,
  interviewsSchema,
  notificationsSchema,
  companiesSchema,
  recruiterJobsSchema,
  recruiterApplicationsSchema,
  countsSchema,
  adminSchema,
  paymentSchema,
} from '@/lib/api/contracts'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Card, CardContent } from '@/components/ui/card'
import { QueryState, Pagination } from '@/components/QueryState'
import { bladeUrl } from '@/lib/env'
import {
  selectCompany,
  toggleApplication,
  type RootState,
  type AppDispatch,
} from '@/app/store/store'
import { useRecruitmentEcho } from '@/features/realtime/useRecruitmentEcho'

const RecruitmentChart = lazy(() => import('./RecruitmentChart'))

function usePrivate<T>(path: string, schema: z.ZodType<T>, page = 1, enabled = true) {
  const session = useContext(SessionContext)
  const userId = session.status === 'authenticated' ? session.user?.id : undefined
  return useQuery({
    queryKey: ['private', userId, path, page],
    queryFn: ({ signal }) => get(path, schema, signal, { page }),
    enabled: enabled && !!userId,
  })
}
function useAction() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: ({
      method,
      path,
      data,
    }: {
      method: 'post' | 'patch' | 'delete'
      path: string
      data?: unknown
    }) => write(method, path, data),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['private'] }),
  })
}
function Blade({ path, label }: { path: string; label: string }) {
  return (
    <a className="text-primary underline" href={bladeUrl(path)}>
      {label} (Blade)
    </a>
  )
}
function Message({ error }: { error: unknown }) {
  return error ? <p role="alert">{errorText(error)}</p> : null
}
function Section({ title, children }: { title: string; children: React.ReactNode }) {
  return (
    <Card>
      <CardContent className="space-y-3">
        <h2 className="text-lg font-semibold">{title}</h2>
        {children}
      </CardContent>
    </Card>
  )
}
const profileForm = z.object({
  headline: z.string().max(255),
  experience_months: z
    .string()
    .regex(/^\d+$/)
    .refine((v) => Number(v) <= 720),
  visibility: z.enum(['private', 'recruiters']),
})
function ProfileForm({ profile }: { profile: z.infer<typeof profileSchema>['data'] }) {
  const action = useAction()
  const form = useForm({
    resolver: zodResolver(profileForm),
    defaultValues: {
      headline: profile.headline ?? '',
      experience_months: String(profile.experience_months ?? 0),
      visibility: profile.visibility,
    },
  })
  return (
    <form
      className="space-y-3"
      onSubmit={form.handleSubmit((data) =>
        action.mutate({
          method: 'patch',
          path: '/api/v1/spa/profile',
          data: { ...data, experience_months: Number(data.experience_months) },
        }),
      )}
    >
      <label>
        Headline
        <Input {...form.register('headline')} />
      </label>
      <p>{form.formState.errors.headline?.message}</p>
      <label>
        Experience (months)
        <Input type="number" min={0} max={720} {...form.register('experience_months')} />
      </label>
      <p>{form.formState.errors.experience_months?.message}</p>
      <label>
        Visibility
        <select className="border rounded p-2" {...form.register('visibility')}>
          <option value="private">Private</option>
          <option value="recruiters">Recruiters</option>
        </select>
      </label>
      <Button disabled={action.isPending}>Save profile</Button>
      {action.isSuccess && <p role="status">Profile saved.</p>}
      <Message error={action.error} />
    </form>
  )
}
export function CandidateDashboard() {
  const profile = usePrivate('/api/v1/spa/profile', profileSchema),
    resumes = usePrivate('/api/v1/spa/resumes', resumesSchema)
  const [page, setPage] = useState(1),
    [savedPage, setSavedPage] = useState(1),
    [interviewPage, setInterviewPage] = useState(1),
    [noticePage, setNoticePage] = useState(1)
  const applications = usePrivate('/api/v1/spa/applications', applicationsSchema, page),
    saved = usePrivate('/api/v1/me/saved-jobs', savedSchema, savedPage),
    interviews = usePrivate('/api/v1/spa/interviews', interviewsSchema, interviewPage),
    notices = usePrivate('/api/v1/spa/notifications', notificationsSchema, noticePage)
  const action = useAction()
  const [file, setFile] = useState<File | null>(null)
  useRecruitmentEcho()
  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-bold">Candidate dashboard</h1>
      <Section title="Profile">
        <QueryState
          pending={profile.isPending && profile.fetchStatus !== 'idle'}
          error={profile.error}
          retry={() => void profile.refetch()}
        />
        {profile.data && <ProfileForm profile={profile.data.data} />}
        <Blade path="/candidate-profile" label="Skills, education and work experience" />
      </Section>
      <Section title="Resumes">
        <QueryState
          pending={resumes.isLoading}
          error={resumes.error}
          retry={() => void resumes.refetch()}
        />
        {resumes.data?.data.map((r) => (
          <p key={r.id}>
            #{r.id} · <Blade path={'/resumes/' + r.id} label={r.name} />
          </p>
        ))}
        <form
          className="space-y-2"
          onSubmit={(e) => {
            e.preventDefault()
            if (file && file.size <= 2097152 && file.type === 'application/pdf') {
              const data = new FormData()
              data.set('resume', file)
              action.mutate({ method: 'post', path: '/api/v1/spa/resumes', data })
            }
          }}
        >
          <label>
            PDF resume (≤ 2 MB)
            <Input
              type="file"
              accept="application/pdf"
              onChange={(e) => setFile(e.target.files?.[0] ?? null)}
            />
          </label>
          <Button
            disabled={
              !file || file.type !== 'application/pdf' || file.size > 2097152 || action.isPending
            }
          >
            Upload resume
          </Button>
        </form>
      </Section>
      <Section title="Applications">
        <QueryState
          pending={applications.isLoading}
          error={applications.error}
          retry={() => void applications.refetch()}
        />
        {applications.data?.data.map((a) => (
          <div key={a.id} className="border-b pb-2">
            <p>
              {a.title ?? 'Job unavailable'} · {a.status}
            </p>
            <Blade path={'/my-job-applications/' + a.id + '/history'} label="History" />{' '}
            {a.can_withdraw && (
              <Button
                variant="outline"
                disabled={action.isPending}
                onClick={() => {
                  if (window.confirm('Withdraw this application?'))
                    action.mutate({
                      method: 'patch',
                      path: '/api/v1/spa/applications/' + a.id + '/withdraw',
                    })
                }}
              >
                Withdraw
              </Button>
            )}
          </div>
        ))}
        {applications.data && (
          <Pagination page={page} last={applications.data.meta.last_page} onPage={setPage} />
        )}
      </Section>
      <Section title="Saved jobs">
        <QueryState
          pending={saved.isLoading}
          error={saved.error}
          retry={() => void saved.refetch()}
        />
        {saved.data?.data.map((j) => (
          <div key={j.id} className="flex gap-3 items-center">
            <Link className="underline" to={'/jobs/' + j.id}>
              {j.title}
            </Link>
            <Button
              variant="outline"
              disabled={action.isPending}
              onClick={() =>
                action.mutate({ method: 'delete', path: '/api/v1/spa/saved-jobs/' + j.id })
              }
            >
              Remove
            </Button>
          </div>
        ))}
        {saved.data && (
          <Pagination page={savedPage} last={saved.data.meta.last_page} onPage={setSavedPage} />
        )}
        <Blade path="/saved-searches" label="Saved searches" />
        <br />
        <Blade path="/recommendations" label="Recommendations" />
      </Section>
      <Section title="Interviews">
        <QueryState
          pending={interviews.isLoading}
          error={interviews.error}
          retry={() => void interviews.refetch()}
        />
        {interviews.data?.data.map((i) => (
          <p key={i.id}>
            {i.starts_at ? new Date(i.starts_at).toLocaleString() : ''} · {i.status} · {i.timezone}
          </p>
        ))}
        {interviews.data && (
          <Pagination
            page={interviewPage}
            last={interviews.data.meta.last_page}
            onPage={setInterviewPage}
          />
        )}
        <Blade path="/my-interviews" label="Calendar and interview details" />
      </Section>
      <Section title="Notifications">
        <QueryState
          pending={notices.isLoading}
          error={notices.error}
          retry={() => void notices.refetch()}
        />
        {notices.data?.data.map((n) => (
          <div key={n.id}>
            {n.type}{' '}
            {!n.read_at && (
              <Button
                variant="outline"
                disabled={action.isPending}
                onClick={() =>
                  action.mutate({
                    method: 'patch',
                    path: '/api/v1/spa/notifications/' + n.id + '/read',
                  })
                }
              >
                Mark read
              </Button>
            )}
          </div>
        ))}
        {notices.data && (
          <Pagination page={noticePage} last={notices.data.meta.last_page} onPage={setNoticePage} />
        )}
      </Section>
      <Message error={action.error} />
      {action.isSuccess && <p role="status">Updated successfully.</p>}
    </div>
  )
}
export function RecruiterDashboard() {
  const [companyPage, setCompanyPage] = useState(1)
  const companies = usePrivate('/api/v1/spa/recruiting-companies', companiesSchema, companyPage)
  const companyId = useSelector((s: RootState) => s.recruitment.companyId)
  const selected = useSelector((s: RootState) => s.recruitment.selected)
  const dispatch = useDispatch<AppDispatch>()
  const [jobPage, setJobPage] = useState(1),
    [appPage, setAppPage] = useState(1),
    [paymentPage, setPaymentPage] = useState(1)
  const prefix = '/api/v1/spa/companies/' + companyId
  const jobs = usePrivate(prefix + '/jobs', recruiterJobsSchema, jobPage, !!companyId),
    apps = usePrivate(prefix + '/applications', recruiterApplicationsSchema, appPage, !!companyId),
    counts = usePrivate(prefix + '/counts', countsSchema, 1, !!companyId)
  const [showPayments, setShowPayments] = useState(false)
  const payments = usePrivate(
    prefix + '/payments',
    paymentSchema,
    paymentPage,
    !!companyId && showPayments,
  )
  const action = useAction()
  useRecruitmentEcho(companyId)
  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-bold">Recruiter dashboard</h1>
      <Section title="Company selection">
        <QueryState
          pending={companies.isLoading}
          error={companies.error}
          retry={() => void companies.refetch()}
        />
        <label>
          Company
          <select
            className="border rounded p-2 w-full"
            value={companyId ?? ''}
            onChange={(e) => {
              dispatch(selectCompany(e.target.value ? Number(e.target.value) : null))
              setJobPage(1)
              setAppPage(1)
              setPaymentPage(1)
              setShowPayments(false)
            }}
          >
            <option value="">Select company</option>
            {companies.data?.data.map((c) => (
              <option key={c.id} value={c.id}>
                {c.name}
              </option>
            ))}
          </select>
        </label>
        {companies.data && (
          <Pagination
            page={companyPage}
            last={companies.data.meta.last_page}
            onPage={(p) => {
              setCompanyPage(p)
              dispatch(selectCompany(null))
            }}
          />
        )}
      </Section>
      {companyId && (
        <>
          <Section title="Recruitment metrics">
            <QueryState
              pending={counts.isLoading}
              error={counts.error}
              retry={() => void counts.refetch()}
            />
            {counts.data && (
              <>
                <p>
                  {counts.data.data.jobs} jobs · {counts.data.data.applications} applications
                </p>
                <Suspense fallback={<p role="status">Loading chart…</p>}>
                  <RecruitmentChart statuses={counts.data.data.statuses} />
                </Suspense>
                <ul>
                  {Object.entries(counts.data.data.statuses).map(([name, count]) => (
                    <li key={name}>
                      {name}: {count}
                    </li>
                  ))}
                </ul>
              </>
            )}
          </Section>
          <Section title="Jobs">
            <Blade path={'/employer-job-post/create?company_id=' + companyId} label="Create job" />
            <QueryState
              pending={jobs.isLoading}
              error={jobs.error}
              retry={() => void jobs.refetch()}
            />
            {jobs.data?.data.map((j) => (
              <div key={j.id} className="border-b pb-3 space-y-2">
                <p>
                  {j.title} · {j.status} · {j.applications} applications
                </p>
                <div className="flex flex-wrap gap-2">
                  <Blade path={'/employer-job-post/' + j.id + '/edit'} label="Edit" />
                  <Blade
                    path={'/employer-job-post/' + j.id + '/applications'}
                    label="ATS details"
                  />
                  <Blade path={'/jobs/' + j.id + '/promotion'} label="Promote job" />
                  {j.can_submit && ['draft', 'rejected'].includes(j.status) && (
                    <Button
                      disabled={action.isPending}
                      onClick={() =>
                        action.mutate({
                          method: 'patch',
                          path: '/api/v1/spa/jobs/' + j.id + '/submit',
                        })
                      }
                    >
                      Submit review
                    </Button>
                  )}
                  {j.can_close && j.status === 'published' && (
                    <Button
                      variant="outline"
                      disabled={action.isPending}
                      onClick={() => {
                        if (window.confirm('Close job?'))
                          action.mutate({
                            method: 'patch',
                            path: '/api/v1/spa/jobs/' + j.id + '/close',
                          })
                      }}
                    >
                      Close
                    </Button>
                  )}
                </div>
              </div>
            ))}
            {jobs.data && (
              <Pagination page={jobPage} last={jobs.data.meta.last_page} onPage={setJobPage} />
            )}
          </Section>
          <Section title="Application pipeline">
            <p>{selected.length} selected</p>
            <QueryState
              pending={apps.isLoading}
              error={apps.error}
              retry={() => void apps.refetch()}
            />
            {apps.data?.data.map((a) => (
              <div key={a.id} className="border-b pb-3">
                <label>
                  <input
                    type="checkbox"
                    checked={selected.includes(a.id)}
                    onChange={() => dispatch(toggleApplication(a.id))}
                  />{' '}
                  {a.candidate} · {a.title} · {a.status}
                </label>
                <div className="flex flex-wrap gap-2">
                  {a.transitions.map((status) => (
                    <Button
                      key={status}
                      size="sm"
                      disabled={action.isPending}
                      onClick={() =>
                        action.mutate({
                          method: 'patch',
                          path: '/api/v1/spa/applications/' + a.id + '/status',
                          data: { expected_status: a.status, status },
                        })
                      }
                    >
                      {status.replaceAll('_', ' ')}
                    </Button>
                  ))}
                  <Blade path={'/job-applications/' + a.id + '/review'} label="Review" />
                  <Blade path={'/job-applications/' + a.id + '/interviews'} label="Interviews" />
                </div>
              </div>
            ))}
            {apps.data && (
              <Pagination page={appPage} last={apps.data.meta.last_page} onPage={setAppPage} />
            )}
          </Section>
          <Section title="Company management">
            <Blade path={'/companies/' + companyId + '/profile'} label="Company profile" />
            <br />
            <Blade path={'/companies/' + companyId + '/members'} label="Recruiters" />
            <br />
            <Blade path={'/companies/' + companyId + '/invitations'} label="Invitations" />
          </Section>
          <Section title="Payments">
            <Button variant="outline" onClick={() => setShowPayments((v) => !v)}>
              {showPayments ? 'Hide' : 'Load'} payment history
            </Button>
            <Blade
              path={'/companies/' + companyId + '/payments'}
              label="Secure payment history and reconciliation"
            />
            {showPayments && (
              <>
                <QueryState
                  pending={payments.isLoading}
                  error={payments.error}
                  retry={() => void payments.refetch()}
                />
                {payments.data?.data.map((p) => (
                  <p key={p.id}>
                    {p.gateway} · {p.currency} · {p.status}{' '}
                    <Blade path={'/payments/' + encodeURIComponent(p.id)} label="Details" />
                  </p>
                ))}
                {payments.data && (
                  <Pagination
                    page={paymentPage}
                    last={payments.data.meta.last_page}
                    onPage={setPaymentPage}
                  />
                )}
              </>
            )}
          </Section>
        </>
      )}
      <Message error={action.error} />
      {action.isSuccess && <p role="status">Updated successfully.</p>}
    </div>
  )
}
export function AdminDashboard() {
  const data = usePrivate('/api/v1/spa/admin', adminSchema)
  return (
    <div className="space-y-5">
      <h1 className="text-2xl font-bold">Admin dashboard</h1>
      <QueryState pending={data.isLoading} error={data.error} retry={() => void data.refetch()} />
      <div className="grid gap-3 sm:grid-cols-3">
        {Object.entries(data.data?.data ?? {}).map(([key, value]) => (
          <Section title={key.replaceAll('_', ' ')} key={key}>
            <p className="text-2xl font-bold">{value}</p>
          </Section>
        ))}
      </div>
      <Section title="Moderation and platform management">
        {['companies', 'jobs', 'reports', 'audit', 'payments'].map((path) => (
          <p key={path}>
            <Blade path={'/platform-admin/' + path} label={path} />
          </p>
        ))}
      </Section>
    </div>
  )
}
