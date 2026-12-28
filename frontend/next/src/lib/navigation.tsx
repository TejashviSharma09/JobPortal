'use client'
import NextLink from 'next/link'
import { useParams as useNextParams, useRouter, useSearchParams as useNextSearchParams } from 'next/navigation'
import type { ComponentProps } from 'react'

export function safeReturnTo(value: unknown): string {
  if (typeof value !== 'string' || !/^\/(candidate|recruiter|admin|jobs)(?:[/?#]|$)/.test(value) ||
    /[\\\x00-\x20]/.test(value)) return '/jobs'
  return value
}
type Props = Omit<ComponentProps<typeof NextLink>, 'href'> & { to: string; state?: { returnTo?: string } }
export function Link({ to, state, ...props }: Props) {
  const href = state?.returnTo ? to + '?returnTo=' + encodeURIComponent(safeReturnTo(state.returnTo)) : to
  return <NextLink {...props} href={href} />
}
export function useParams() { return useNextParams<Record<string, string>>() }
export function useSearchParams() { return [useNextSearchParams()] as const }
export function useNavigate() { const router = useRouter(); return (path: string) => router.push(path) }
export function useLocation() {
  const params = useNextSearchParams()
  return { state: { returnTo: safeReturnTo(params.get('returnTo')) } }
}
