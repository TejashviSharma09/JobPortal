import Link from 'next/link'

export default function NotFound() {
  return (
    <section className="space-y-4 rounded-xl border border-slate-200 bg-white p-8">
      <h1 className="text-2xl font-bold">Page not found</h1>
      <p className="text-slate-600">This listing may no longer be available.</p>
      <Link href="/jobs" className="font-semibold text-blue-800 underline">Browse jobs</Link>
    </section>
  )
}
