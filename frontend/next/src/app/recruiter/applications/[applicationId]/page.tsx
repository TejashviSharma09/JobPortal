'use client'
import dynamic from 'next/dynamic'
const Page = dynamic(() => import('@/features/workflows/AdminReviewWorkflows').then(m => m.ApplicationReviewPage), { ssr: false, loading: () => <p role="status">Loading…</p> })
export default function RoutePage() { return <Page /> }
