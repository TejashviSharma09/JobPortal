import { useContext, useState } from 'react'
import { Link } from 'react-router'
import { z } from 'zod'
import { SessionContext } from '@/features/auth/session'
import { errorText, write } from '@/lib/api/client'
import { useTranslation } from 'react-i18next'

const schema=z.object({data:z.array(z.object({id:z.number(),title:z.string(),location:z.string().nullable()}))})
export function SemanticJobsPanel() {
  const session=useContext(SessionContext)
  const {t}=useTranslation()
  const [query,setQuery]=useState('')
  const [seed,setSeed]=useState('')
  const [hybrid,setHybrid]=useState(false)
  const [results,setResults]=useState<z.infer<typeof schema>['data'] | null>(null)
  const [error,setError]=useState('')
  const [busy,setBusy]=useState(false)
  if (session.status!=='authenticated') return null
  return <section className="rounded border p-4 space-y-3">
    <h2 className="font-semibold">{t('AI job discovery')}</h2>
    <p>{t('Separate semantic results; standard search filters above do not apply here.')}</p>
    <form className="space-y-2" onSubmit={async e=>{
      e.preventDefault();setBusy(true);setError('');setResults(null)
      try {
        const result=await write('post','/api/v1/spa/ai/jobs/search',seed?{job_id:Number(seed),hybrid}:{query,hybrid})
        setResults(schema.parse(result).data)
      } catch(e) {setError(errorText(e))} finally {setBusy(false)}
    }}>
      <label className="block">{t('Describe a job')}<input className="w-full border p-2 rounded" disabled={busy||!!seed} required={!seed} maxLength={1000} value={query} onChange={e=>setQuery(e.target.value)} /></label>
      <label className="block">{t('Or similar jobs to job ID')}<input className="w-full border p-2 rounded" type="number" min="1" step="1" disabled={busy} value={seed} onChange={e=>setSeed(e.target.value)}/></label>
      <label className="block"><input type="checkbox" checked={hybrid} disabled={busy} onChange={e=>setHybrid(e.target.checked)}/> {t('Combine exact keywords with semantic search')}</label>
      <button className="rounded border px-3 py-2" disabled={busy}>{t(busy?'Searching…':'AI search')}</button>
    </form>
    {error && <p role="alert">{error} {t('Use standard search if unavailable.')}</p>}
    {results && <ul>{results.map(job=><li key={job.id}><Link className="underline" to={'/jobs/'+job.id}>{job.title}</Link> {job.location}</li>)}</ul>}
    {results?.length===0 && <p>{t('No current matching jobs.')}</p>}
  </section>
}
