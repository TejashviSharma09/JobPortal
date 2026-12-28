'use client'

import { useState } from 'react'
import { Link } from '@/lib/navigation'
import { useMutation, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'
import { get, write, envelope, errorText } from '@/lib/api/client'
import { Button } from '@/components/ui/button'
import { ActionForm, Panel } from '@/features/workflows/shared'
import { safeHttps } from '@/features/workflows/url'

const providers = envelope(z.array(z.enum(['google', 'github', 'facebook', 'linkedin', 'x'])))
const pending = envelope(
  z.object({ provider: z.string(), verified: z.boolean(), email: z.string().nullable() }),
)
export function SocialButtons({ purpose }: { purpose: 'login' | 'signup' }) {
  const { t } = useTranslation()
  const q = useQuery({
    queryKey: ['social-providers'],
    queryFn: ({ signal }) => get('/spa-auth/providers', providers, signal),
  })
  const a = useMutation({
    mutationFn: async (provider: string) => {
      const r = envelope(z.object({ url: z.url() })).parse(
        await write('post', '/spa-auth/social/' + provider + '/' + purpose),
      )
      const url = safeHttps(r.data.url)
      if (!url) throw new Error('Invalid provider URL')
      window.location.assign(url)
    },
  })
  // OAuth necessarily leaves the SPA for the provider consent page; callback is Laravel.
  return (
    <div className="space-y-2">
      {q.data?.data.map((p) => (
        <Button
          key={p}
          type="button"
          variant="outline"
          disabled={a.isPending}
          onClick={() => a.mutate(p)}
        >
          {t('Continue with')} {p}
        </Button>
      ))}
      {a.error && <p role="alert">{t(errorText(a.error))}</p>}
    </div>
  )
}
export function SocialSignupPage() {
  const q = useQuery({
    queryKey: ['social-signup'],
    queryFn: ({ signal }) => get('/spa-auth/social-signup', pending, signal),
    retry: false,
  })
  const { t } = useTranslation()
  const a = useMutation({
    mutationFn: (v: Record<string, unknown>) =>
      write(
        'post',
        q.data?.data.verified ? '/spa-auth/social-signup/finish' : '/spa-auth/social-signup/email',
        v,
      ),
    onSuccess: () => {
      // Reset the complete browser session/query tree after signup.
      // eslint-disable-next-line @next/next/no-location-assign-relative-destination
      if (q.data?.data.verified) window.location.assign('/jobs')
    },
  })
  return (
    <Panel title="Social signup">
      {q.isLoading && <p>{t('Loading…')}</p>}
      {q.error && (
        <p role="alert">
          {t(errorText(q.error))} <Link to="/register">{t('Register')}</Link>
        </p>
      )}
      {q.data && (
        <>
          <p>{q.data.data.provider}</p>
          {q.data.data.verified ? (
            <ActionForm
              fields={[
                {
                  name: 'email',
                  label: 'Email',
                  type: 'email',
                  value: q.data.data.email,
                  readonly: true,
                },
                { name: 'name', label: 'Name', required: true },
                { name: 'password', label: 'Password', type: 'password', required: true },
                {
                  name: 'password_confirmation',
                  label: 'Confirm password',
                  type: 'password',
                  required: true,
                },
              ]}
              label="Finish signup"
              busy={a.isPending}
              submit={(v) => a.mutate(v)}
            />
          ) : (
            <ActionForm
              fields={[{ name: 'email', label: 'Email', type: 'email', required: true }]}
              label="Send verification email"
              busy={a.isPending}
              submit={(v) => a.mutate(v)}
            />
          )}
        </>
      )}
      {a.isSuccess && !q.data?.data.verified && (
        <p role="status">{t('Open the verification link in this browser.')}</p>
      )}
      {a.error && <p role="alert">{t(errorText(a.error))}</p>}
    </Panel>
  )
}
export function ForgotPasswordPage() {
  const { t } = useTranslation()
  const a = useMutation({
    mutationFn: (v: Record<string, unknown>) => write('post', '/spa-auth/forgot-password', v),
  })
  return (
    <Panel title="Forgot password">
      <ActionForm
        fields={[{ name: 'email', label: 'Email', type: 'email', required: true }]}
        label="Send reset link"
        busy={a.isPending}
        submit={(v) => a.mutate(v)}
      />
      {a.isSuccess && (
        <p role="status">{t('If the address is registered, a reset link will be sent.')}</p>
      )}
      {a.error && <p role="alert">{t(errorText(a.error))}</p>}
    </Panel>
  )
}
export function ResetPasswordPage() {
  const [values] = useState(() => new URLSearchParams(window.location.hash.slice(1)))
  const { t } = useTranslation()
  const a = useMutation({
    mutationFn: (v: Record<string, unknown>) =>
      write('post', '/spa-auth/reset-password', { ...v, token: values.get('token') }),
    onSuccess: () => window.location.replace('/login'),
  })
  return (
    <Panel title="Reset password">
      {!values.get('token') ? (
        <Link className="underline" to="/forgot-password">
          {t('Request a new link')}
        </Link>
      ) : (
        <ActionForm
          fields={[
            {
              name: 'email',
              label: 'Email',
              type: 'email',
              value: values.get('email'),
              required: true,
            },
            { name: 'password', label: 'Password', type: 'password', required: true },
            {
              name: 'password_confirmation',
              label: 'Confirm password',
              type: 'password',
              required: true,
            },
          ]}
          label="Reset password"
          busy={a.isPending}
          submit={(v) => a.mutate(v)}
        />
      )}
      {a.error && <p role="alert">{t(errorText(a.error))}</p>}
    </Panel>
  )
}
export function VerifyEmailPage() {
  const { t } = useTranslation()
  const a = useMutation({ mutationFn: () => write('post', '/spa-auth/verify-email') })
  return (
    <Panel title="Verify your email">
      <p>{t('Open the verification link in this browser.')}</p>
      <Button disabled={a.isPending} onClick={() => a.mutate()}>
        {t('Resend verification')}
      </Button>
      {a.isSuccess && <p role="status">{t('Check your email.')}</p>}
      {a.error && <p role="alert">{t(errorText(a.error))}</p>}
      <Link to="/candidate" className="block underline">
        {t('Refresh session')}
      </Link>
    </Panel>
  )
}
