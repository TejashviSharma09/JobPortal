import { publicMetadata } from '@/lib/seo'
import type { Metadata } from 'next'
import Link from 'next/link'
import { notFound } from 'next/navigation'
import { publicId } from '@/lib/job-query'
import { getCompany } from '@/lib/jobs.server'

export const dynamic = 'force-dynamic'
type Props = { params: Promise<{ companyId: string }> }

async function companyFor(params: Props['params']) {
  const id = publicId((await params).companyId)
  if (id === null) notFound()
  const company = await getCompany(id)
  if (!company) notFound()
  return company
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const company = await companyFor(params)
  return publicMetadata('/companies/'+company.id,company.name,company.description ?? undefined)
}

export default async function CompanyPage({ params }: Props) {
  const company = await companyFor(params)
  return (
    <article className="space-y-4">
      <Link href="/jobs" className="text-sm font-semibold text-blue-800">← Back to jobs</Link>
      <div className="space-y-3 rounded-xl border border-slate-200 bg-white p-6">
        <h1 className="text-3xl font-bold">{company.name}</h1>
        <p className="whitespace-pre-wrap text-slate-700">{company.description || 'No company description provided.'}</p>
      </div>
    </article>
  )
}
