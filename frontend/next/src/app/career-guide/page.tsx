import { searchJobs } from '@/app/jobs/actions'
import Link from 'next/link'
import { publicMetadata } from '@/lib/seo'
export const revalidate = 3600
export const metadata = publicMetadata('/career-guide','Application guide')
export default function Page() {
 return <article className="space-y-4"><h1 className="text-3xl font-bold">How to apply</h1><ol className="list-decimal pl-6 space-y-2"><li>Explore available jobs and review the requirements.</li><li>Sign in with a verified candidate account.</li><li>Choose a saved resume or upload a PDF and provide your expected salary.</li><li>Track progress in your candidate dashboard.</li></ol><form action={searchJobs} className="flex gap-3"><input className="border rounded p-2" name="q" aria-label="Job keyword" maxLength={200} /><button className="rounded bg-primary text-primary-foreground px-4">Search jobs</button></form><Link className="underline" href="/jobs">Explore jobs</Link></article>
}
