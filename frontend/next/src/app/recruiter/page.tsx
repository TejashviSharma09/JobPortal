'use client'
import dynamic from 'next/dynamic'
const Page = dynamic(() => import('@/features/dashboard/pages/DashboardPages').then(m => m.RecruiterDashboard), { ssr: false, loading: () => <p role="status">Loading…</p> })
export default function RoutePage() { return <Page /> }
