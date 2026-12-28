import Link from 'next/link'
export default function Forbidden() { return <section><h1 className="text-2xl font-bold">Access denied</h1><p>This account cannot access that dashboard.</p><Link className="underline" href="/jobs">Back to jobs</Link></section> }
