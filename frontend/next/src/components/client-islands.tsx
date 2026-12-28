'use client'
import dynamic from 'next/dynamic'
export const AccountNav = dynamic(() => import('./account-nav'), { ssr: false })
export const JobActions = dynamic(() => import('@/features/jobs/JobActions').then(m => m.JobActions), { ssr: false, loading: () => <p>Loading application options…</p> })
