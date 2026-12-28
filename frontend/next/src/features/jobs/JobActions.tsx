'use client'

import { useTranslation } from 'react-i18next'
import { useContext, useState, useRef } from 'react'
import { Link } from '@/lib/navigation'
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { paths } from '@/app/router/paths'
import { SessionContext } from '@/features/auth/session'
import { get, write, errorText } from '@/lib/api/client'
import { resumesSchema } from '@/lib/api/contracts'

const applySchema = z.object({
  salary: z
    .string()
    .regex(/^[1-9]\d{0,6}$/)
    .refine((s) => Number(s) <= 1000000),
  currency: z.string().regex(/^[A-Z]{3}$/),
  period: z.enum(['hourly', 'monthly', 'annually']),
})
export function JobActions({ jobId }: { jobId: number }) {
  const { t } = useTranslation()

  const session = useContext(SessionContext)
  const qc = useQueryClient()
  const userId = session.status === 'authenticated' ? session.user?.id : undefined
  const resumes = useQuery({
    queryKey: ['private', userId, '/api/v1/spa/resumes', 1],
    queryFn: ({ signal }) => get('/api/v1/spa/resumes', resumesSchema, signal),
    enabled: !!userId,
  })

  const [file, setFile] = useState<File | null>(null)
  const [resumeId, setResumeId] = useState('')
  const [message, setMessage] = useState('')
  const form = useForm<z.infer<typeof applySchema>>({
    resolver: zodResolver(applySchema),
    defaultValues: { salary: '', currency: 'INR', period: 'monthly' },
  })
  const saveKey = useRef<string | null>(null)
  const save = useMutation({
    mutationFn: () =>
      write(
        'post',
        '/api/v1/me/saved-jobs',
        { job_id: jobId },
        { 'Idempotency-Key': (saveKey.current ??= crypto.randomUUID()) },
      ),
    onSuccess: () => {
      setMessage('Job saved.')
      saveKey.current = null
      void qc.invalidateQueries({ queryKey: ['private'] })
    },
  })
  const apply = useMutation({
    mutationFn: async (data: z.infer<typeof applySchema>) => {
      const body = new FormData()
      body.set('expected_salary', data.salary)
      body.set('expected_salary_currency', data.currency)
      body.set('expected_salary_period', data.period)
      if (resumeId) body.set('resume_id', resumeId)
      else if (file && file.size <= 2097152 && file.type === 'application/pdf') body.set('cv', file)
      else throw new Error('Choose a PDF up to 2 MB or a saved resume.')
      await write('post', '/api/v1/spa/jobs/' + jobId + '/applications', body)
    },
    onSuccess: () => {
      setMessage('Application submitted.')
      void qc.invalidateQueries({ queryKey: ['private'] })
    },
  })
  return (
    <div className="space-y-4">
          {session.status === 'authenticated' && session.roles.includes('candidate') ? (
            <>
              <Button disabled={save.isPending || save.isSuccess} onClick={() => save.mutate()}>
                {t('Save job')}
              </Button>
              <form
                className="grid gap-3"
                onSubmit={form.handleSubmit((data) => apply.mutate(data))}
              >
                <h2 className="font-bold">{t('Apply for job')}</h2>
                <label>
                  {t('Expected salary')}
                  <Input inputMode="numeric" {...form.register('salary')} />
                </label>
                <p className="text-destructive">{form.formState.errors.salary?.message}</p>
                <label>
                  {t('Currency')}
                  <Input maxLength={3} {...form.register('currency')} />
                </label>
                <p className="text-destructive">{form.formState.errors.currency?.message}</p>
                <label>
                  {t('Period')}
                  <select className="border rounded p-2" {...form.register('period')}>
                    <option value="hourly">{t('Hourly')}</option>
                    <option value="monthly">{t('Monthly')}</option>
                    <option value="annually">{t('Annually')}</option>
                  </select>
                </label>
                <label>
                  {t('Saved resume')}
                  <select
                    className="border rounded p-2"
                    value={resumeId}
                    onChange={(e) => setResumeId(e.target.value)}
                  >
                    <option value="">{t('Upload a new PDF')}</option>
                    {resumes.data?.data.map((resume) => (
                      <option key={resume.id} value={resume.id}>
                        {resume.name}
                      </option>
                    ))}
                  </select>
                </label>
                <label>
                  {t('Or upload CV (PDF, maximum 2 MB)')}
                  <Input
                    type="file"
                    accept="application/pdf"
                    disabled={!!resumeId}
                    onChange={(e) => setFile(e.target.files?.[0] ?? null)}
                  />
                </label>
                <Button disabled={apply.isPending || apply.isSuccess}>
                  {t('Submit application')}
                </Button>
              </form>
            </>
          ) : (
            <Link
              to={paths.login}
              state={{ returnTo: paths.job(jobId) }}
              className="text-primary underline"
            >
              {t('Sign in to apply or save')}
            </Link>
          )}
          {message && <p role="status">{message}</p>}
          {(save.error || apply.error) && (
            <p role="alert">{errorText(save.error || apply.error)}</p>
          )}
      </div>
  )
}
