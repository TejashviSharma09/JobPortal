'use client'
import dynamic from 'next/dynamic'
const Page = dynamic(() => import('@/features/auth/pages/NativeAuthPages').then(m => m.ForgotPasswordPage), { ssr: false, loading: () => <p role="status">Loading…</p> })
export default function RoutePage() { return <Page /> }
