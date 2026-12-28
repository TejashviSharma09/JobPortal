import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { zodResolver } from '@hookform/resolvers/zod'
import { z } from 'zod'
import { Link, useLocation } from 'react-router'
import { useQueryClient } from '@tanstack/react-query'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { paths } from '@/app/router/paths'
import { bladeUrl } from '@/lib/env'
import { ApiError, errorText, write } from '@/lib/api/client'
import { clearSelection, store } from '@/app/store/store'

const loginSchema = z.object({ email: z.email(), password: z.string().min(1) })
const registerSchema = loginSchema
  .extend({
    name: z.string().min(1).max(255),
    password: z.string().min(12),
    password_confirmation: z.string(),
  })
  .refine((v) => v.password === v.password_confirmation, {
    path: ['password_confirmation'],
    message: 'Passwords must match',
  })
export function LoginPage() {
  const form = useForm({ resolver: zodResolver(loginSchema) })
  const [challenge, setChallenge] = useState(false)
  const [code, setCode] = useState('')
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)
  const qc = useQueryClient()
  const location = useLocation()
  async function complete() {
    store.dispatch(clearSelection())
    await qc.cancelQueries()
    qc.clear()
    const target = location.state?.returnTo
    window.location.assign(
      typeof target === 'string' && /^\/(candidate|recruiter|admin|jobs)(?:[/?#]|$)/.test(target)
        ? target
        : paths.jobs,
    )
  }
  async function submit(data: z.infer<typeof loginSchema>) {
    setMessage('')
    try {
      const result = z
        .object({ data: z.object({ two_factor: z.boolean() }) })
        .parse(await write('post', '/spa-auth/login', data))
      if (result.data.two_factor) {
        setChallenge(true)
        form.reset()
      } else await complete()
    } catch (error) {
      if (error instanceof ApiError && error.fields.email)
        form.setError('email', { message: error.fields.email[0] })
      setMessage(errorText(error))
    }
  }
  async function verify() {
    setBusy(true)
    setMessage('')
    try {
      await write('post', '/spa-auth/two-factor', { code })
      await complete()
    } catch (error) {
      setMessage(errorText(error))
    } finally {
      setBusy(false)
    }
  }
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">Sign in</h1>
      {message && <p role="alert">{message}</p>}
      {challenge ? (
        <form
          className="space-y-3"
          onSubmit={(event) => {
            event.preventDefault()
            void verify()
          }}
        >
          <label htmlFor="mfa">Security or recovery code</label>
          <Input
            id="mfa"
            value={code}
            onChange={(event) => setCode(event.target.value)}
            autoComplete="one-time-code"
            maxLength={40}
            required
          />
          <Button disabled={busy}>Verify</Button>
          <Button
            type="button"
            variant="outline"
            onClick={() => {
              setChallenge(false)
              setCode('')
            }}
          >
            Start again
          </Button>
        </form>
      ) : (
        <form className="space-y-3" onSubmit={form.handleSubmit(submit)}>
          <label htmlFor="email">Email</label>
          <Input id="email" type="email" autoComplete="email" {...form.register('email')} />
          <p className="text-destructive">{form.formState.errors.email?.message}</p>
          <label htmlFor="password">Password</label>
          <Input
            id="password"
            type="password"
            autoComplete="current-password"
            {...form.register('password')}
          />
          <Button disabled={form.formState.isSubmitting}>Sign in</Button>
        </form>
      )}
      <p>
        <Link className="text-primary underline" to={paths.register}>
          Create account
        </Link>
      </p>
      <p>
        <a className="text-primary underline" href={bladeUrl('/forgot-password')}>
          Forgot password
        </a>
      </p>
      <p>
        <a className="text-primary underline" href={bladeUrl('/auth/create')}>
          Social sign-in and account recovery (Blade)
        </a>
      </p>
    </div>
  )
}
export function RegisterPage() {
  const form = useForm({ resolver: zodResolver(registerSchema) })
  const [message, setMessage] = useState('')
  const [created, setCreated] = useState(false)
  const qc = useQueryClient()
  async function submit(data: z.infer<typeof registerSchema>) {
    try {
      await write('post', '/spa-auth/register', data)
      setCreated(true)
      void qc.invalidateQueries({ queryKey: ['session'] })
    } catch (error) {
      setMessage(errorText(error))
      if (error instanceof ApiError)
        for (const field of ['name', 'email', 'password', 'password_confirmation'] as const)
          if (error.fields[field]?.[0]) form.setError(field, { message: error.fields[field][0] })
    }
  }
  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">Register</h1>
      {created ? (
        <p>
          Account created.{' '}
          <a className="underline" href={bladeUrl('/email/verify')}>
            Verify your email or resend the message.
          </a>
        </p>
      ) : (
        <form className="space-y-3" onSubmit={form.handleSubmit(submit)}>
          {(['name', 'email', 'password', 'password_confirmation'] as const).map((field) => (
            <div key={field}>
              <label htmlFor={field}>{field.replace('_', ' ')}</label>
              <Input
                id={field}
                type={
                  field.startsWith('password') ? 'password' : field === 'email' ? 'email' : 'text'
                }
                {...form.register(field)}
              />
              <p className="text-destructive">{form.formState.errors[field]?.message}</p>
            </div>
          ))}
          {message && <p role="alert">{message}</p>}
          <Button disabled={form.formState.isSubmitting}>Register</Button>
        </form>
      )}
      <Link className="text-primary underline" to={paths.login}>
        Back to sign in
      </Link>
    </div>
  )
}
