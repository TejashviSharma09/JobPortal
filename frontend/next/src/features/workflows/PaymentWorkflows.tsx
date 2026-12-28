'use client'

import { useContext, useState } from 'react'
import { Link, useParams, useNavigate } from '@/lib/navigation'
import { z } from 'zod'
import { useTranslation } from 'react-i18next'
import { useMutation, useQueryClient } from '@tanstack/react-query'
import { SessionContext } from '@/features/auth/session'
import { envelope, write, errorText, ApiError } from '@/lib/api/client'
import { QueryState } from '@/components/QueryState'
import { Button } from '@/components/ui/button'
import { ActionForm, Panel, Feedback } from './shared'
import { text, id, useWorkflow, useWorkflowAction } from './api'
import { safeHttps } from './url'
const quote = envelope(
  z.object({
    job_id: id,
    title: z.string(),
    default: text,
    gateways: z.array(z.object({ key: z.string(), amount: z.number(), currency: z.string() })),
  }),
)
const order = envelope(
  z.object({
    id: z.uuid(),
    job_id: id,
    gateway: z.string(),
    amount: z.number(),
    currency: z.string(),
    status: z.string(),
    paid: z.boolean(),
    review_required: z.boolean(),
    checkout_url: text,
    qr_url: text,
    can_reconcile: z.boolean(),
  }),
)
const attemptSchema = z.object({ key: z.uuid(), gateway: z.string() })
function useConfirmPassword() {
  const qc = useQueryClient()
  return useMutation({
    mutationFn: (password: unknown) => write('post', '/spa-auth/confirm-password', { password }),
    onSuccess: () => void qc.invalidateQueries({ queryKey: ['private'] }),
  })
}
export function ConfirmPassword({ needed }: { needed: boolean }) {
  const { t } = useTranslation()
  const a = useConfirmPassword()
  if (!needed) return null
  return (
    <Panel title="Confirm password">
      <ActionForm
        fields={[{ name: 'password', label: 'Password', type: 'password', required: true }]}
        label="Confirm password"
        busy={a.isPending}
        submit={(v) => a.mutate(v.password)}
      />
      {a.error && <p role="alert">{t(errorText(a.error))}</p>}
    </Panel>
  )
}
export function CheckoutPage() {
  const { jobId } = useParams()
  const session = useContext(SessionContext)
  const userId = session.status === 'authenticated' ? session.user?.id : undefined
  const path = '/jobs/' + jobId + '/promotion'
  const q = useWorkflow(path, quote)
  const navigate = useNavigate()
  const { t, i18n } = useTranslation()
  const [gateway, setGateway] = useState('')
  const [message, setMessage] = useState('')
  const key = 'jobportal:checkout:' + userId + ':' + jobId
  const a = useMutation({
    mutationFn: async () => {
      const selected = gateway || q.data?.data.default
      if (!selected || !userId) throw new Error('Choose a payment gateway.')
      const existing = localStorage.getItem(key)
      const attempt = existing
        ? attemptSchema.parse(JSON.parse(existing))
        : { key: crypto.randomUUID(), gateway: selected }
      if (attempt.gateway !== selected)
        throw new Error('Retry with the originally selected gateway.')
      localStorage.setItem(key, JSON.stringify(attempt))
      const result = envelope(z.object({ id: z.uuid() })).parse(
        await write('post', '/api/v1/spa' + path, {
          gateway: attempt.gateway,
          request_key: attempt.key,
        }),
      )
      return result.data.id
    },
    onSuccess: (id) => {
      void navigate('/recruiter/payments/' + id)
    },
    onError: () =>
      setMessage(
        'Retry the same gateway. Do not start a second payment if the first outcome is uncertain.',
      ),
  })
  return (
    <div className="space-y-4">
      <Link to="/recruiter" className="underline">
        {t('Back to dashboard')}
      </Link>
      <Panel title="Promote job">
        <ConfirmPassword
          needed={
            (q.error instanceof ApiError && q.error.status === 423) ||
            (a.error instanceof ApiError && a.error.status === 423)
          }
        />
        <QueryState pending={q.isLoading} error={q.error} retry={() => void q.refetch()} />
        {q.data && (
          <>
            <p>{q.data.data.title}</p>
            <form
              className="space-y-3"
              onSubmit={(e) => {
                e.preventDefault()
                a.mutate()
              }}
            >
              {q.data.data.gateways.map((g) => (
                <label key={g.key} className="flex items-center gap-3 border rounded p-3">
                  <input
                    type="radio"
                    name="gateway"
                    checked={(gateway || q.data?.data.default) === g.key}
                    onChange={() => setGateway(g.key)}
                  />
                  {g.key} ·{' '}
                  {new Intl.NumberFormat(i18n.language, {
                    style: 'currency',
                    currency: g.currency,
                  }).format(g.amount / 100)}
                </label>
              ))}
              <Button disabled={a.isPending || !q.data.data.gateways.length}>
                {t('Continue to secure payment')}
              </Button>
            </form>
          </>
        )}
        {a.error && (
          <p role="alert">
            {t(errorText(a.error))} {t(message)}
          </p>
        )}
      </Panel>
    </div>
  )
}
export function PaymentStatusPage() {
  const navigate = useNavigate()
  const { orderId } = useParams()
  const session = useContext(SessionContext)
  const userId = session.status === 'authenticated' ? session.user?.id : undefined
  const path = '/payments/' + orderId
  const q = useWorkflow(path, order)
  const a = useWorkflowAction()
  const { t, i18n } = useTranslation()
  const r = q.data?.data
  const checkout = safeHttps(r?.checkout_url ?? null),
    qr = safeHttps(r?.qr_url ?? null)
  return (
    <div className="space-y-4">
      <Link to="/recruiter" className="underline">
        {t('Back to dashboard')}
      </Link>
      <Panel title="Payment status">
        <ConfirmPassword
          needed={
            (q.error instanceof ApiError && q.error.status === 423) ||
            (a.error instanceof ApiError && a.error.status === 423)
          }
        />
        <QueryState pending={q.isLoading} error={q.error} retry={() => void q.refetch()} />
        {r && (
          <>
            <p>
              {r.gateway} ·{' '}
              {new Intl.NumberFormat(i18n.language, {
                style: 'currency',
                currency: r.currency,
              }).format(r.amount / 100)}{' '}
              · {t(r.status)}
            </p>
            {r.review_required ? (
              <p role="alert">{t('Payment requires support review.')}</p>
            ) : r.paid ? (
              <p role="status">{t('Payment verified.')}</p>
            ) : (
              <>
                <p>{t('Payment is not yet verified.')}</p>
                {checkout && (
                  <a className="underline" href={checkout} rel="noreferrer">
                    {t('Open payment checkout')}
                  </a>
                )}
                {qr && (
                  // Do not send signed payment QR URLs into a server-side image optimizer.
                  // eslint-disable-next-line @next/next/no-img-element
                  <img
                    className="w-56"
                    src={qr}
                    alt={t('Scan with your UPI application')}
                    referrerPolicy="no-referrer"
                  />
                )}
                {r.can_reconcile && (
                  <Button
                    disabled={a.isPending}
                    onClick={() => a.mutate({ method: 'post', path: path + '/reconcile' })}
                  >
                    {t('Check payment status')}
                  </Button>
                )}
              </>
            )}
            <Button variant="outline" onClick={() => void q.refetch()}>
              {t('Refresh')}
            </Button>
            {r.paid && !r.review_required && (
              <Button
                variant="outline"
                onClick={() => {
                  if (confirm(t('Start a new payment for this job?'))) {
                    localStorage.removeItem('jobportal:checkout:' + userId + ':' + r.job_id)
                    void navigate('/recruiter/checkout/' + r.job_id)
                  }
                }}
              >
                {t('Start another payment')}
              </Button>
            )}
          </>
        )}
        <Feedback action={a} />
      </Panel>
    </div>
  )
}
