'use client'

import Link from 'next/link'

export default function ErrorPage({ reset }: { error: Error & { digest?: string }, reset: () => void }) {
  return (
    <section role="alert" className="space-y-4 rounded-xl border border-slate-200 bg-white p-8">
      <h1 className="text-2xl font-bold">Unable to load this page</h1>
      <p className="text-slate-600">JobPortal is temporarily unavailable. Please try again.</p>
      <div className="flex flex-wrap items-center gap-4">
        <button type="button" onClick={reset} className="rounded-md bg-blue-700 px-4 py-2 font-semibold text-white">Try again</button>
        <Link href="/jobs" className="text-blue-800 underline">Browse jobs</Link>
      </div>
    </section>
  )
}
