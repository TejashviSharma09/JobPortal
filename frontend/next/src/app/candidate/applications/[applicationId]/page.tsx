'use client'
import dynamic from 'next/dynamic'
const Page = dynamic(() => import('@/features/workflows/CandidateWorkflows').then(m => m.ApplicationHistoryPage), { ssr: false, loading: () => <p role="status">Loading…</p> })
export default function RoutePage() { return <Page /> }
