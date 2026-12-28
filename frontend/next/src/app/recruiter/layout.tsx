import { RoleView } from '@/components/role-view'
import { requireRole } from '@/lib/session.server'
import type { ReactNode } from 'react'
export const dynamic = 'force-dynamic'
export default async function Layout({ children }: { children: ReactNode }) {
 await requireRole('recruiter')
 return <section className="space-y-5"><RoleView role="recruiter">{children}</RoleView></section>
}
