'use client'
import dynamic from 'next/dynamic'
const Page = dynamic(() => import('@/features/workflows/PaymentWorkflows').then(m => m.PaymentStatusPage), { ssr: false, loading: () => <p role="status">Loading…</p> })
export default function RoutePage() { return <Page /> }
