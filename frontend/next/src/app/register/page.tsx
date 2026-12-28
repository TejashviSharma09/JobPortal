'use client'
import dynamic from 'next/dynamic'
const Page = dynamic(() => import('@/features/auth/pages/AuthPages').then(m => m.RegisterPage), { ssr: false, loading: () => <p role="status">Loading…</p> })
export default function RoutePage() { return <Page /> }
