import { useEffect, useRef, useState } from 'react'
import { api, write, errorText } from '@/lib/api/client'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'

const stateSchema = z.object({id:z.string().uuid(),status:z.string(),result:z.unknown().optional()})
const features = ['job-description','resume-parse','resume-gap','interview-questions','analytics'] as const
export function AIDraftPanel({companyId, initialTitle = ''}:{companyId:number;initialTitle?:string}) {
  const {t}=useTranslation()
  const [feature,setFeature]=useState<string>('job-description')
  const [title,setTitle]=useState(initialTitle)
  const [text,setText]=useState('')
  const [requirements,setRequirements]=useState('')
  const [state,setState]=useState<z.infer<typeof stateSchema>>()
  const [error,setError]=useState('')
  const [busy,setBusy]=useState(false)
  const [pdf,setPdf]=useState<File | null>(null)
  const [approved,setApproved]=useState(false)
  const key=useRef<string | null>(null)
  const path='/api/v1/spa/companies/'+companyId+'/ai/requests'
  useEffect(()=>{
    if (!state || !['queued','running'].includes(state.status)) return
    const controller=new AbortController()
    const timer=setTimeout(async()=>{
      try {
        const r=await api.get(path+'/'+state.id,{signal:controller.signal})
        if (!controller.signal.aborted) setState(stateSchema.parse(r.data))
      } catch(e) { if(!controller.signal.aborted) setError(errorText(e)) }
    },2000)
    return ()=>{clearTimeout(timer);controller.abort()}
  },[state,path])
  const pending=busy || (!!state && ['queued','running'].includes(state.status) && !error)
  return <section className="space-y-2 rounded border p-4">
    <h3 className="font-semibold">{t('AI drafts (review required)')}</h3>
    <p>{t('Use synthetic or approved redacted text only. Nothing is saved to the job automatically.')}</p>
    {import.meta.env.VITE_AIENGINE_DOCUMENTS_ENABLED === 'true' && <div className="border rounded p-2 space-y-2">
      <p>Extract a synthetic or approved redacted PDF locally. Review and remove identifiers before generating a draft.</p>
      <input type="file" accept="application/pdf" disabled={pending} onChange={e=>setPdf(e.target.files?.[0]??null)} />
      <label><input type="checkbox" checked={approved} onChange={e=>setApproved(e.target.checked)} /> Approved synthetic/redacted PDF</label>
      <button type="button" disabled={!pdf||!approved||pending} onClick={async()=>{
        if(!pdf)return
        setBusy(true);setError('')
        try {
          const body=new FormData();body.append('pdf',pdf);body.append('approved_synthetic','1')
          await api.get('/sanctum/csrf-cookie')
          const r=await api.post('/api/v1/spa/companies/'+companyId+'/ai/documents/extract',body,{timeout:120000})
          const value=z.object({pages:z.array(z.object({page:z.number(),text:z.string(),mode:z.string()}))}).parse(r.data)
          setText(value.pages.map(p=>'[page '+p.page+' '+p.mode+'] '+p.text).join('\n').slice(0,12000));setFeature('resume-parse');key.current=null
        }catch(e){setError(errorText(e))}finally{setBusy(false);setPdf(null);setApproved(false)}
      }}>Extract and review</button>
    </div>}
    <form className="space-y-2" onSubmit={async e=>{
      e.preventDefault();setBusy(true);setError('');setState(undefined)
      try {
        key.current ??= crypto.randomUUID()
        const result=await write('post',path,{feature,title,text,requirements:requirements.split('\n').map(x=>x.trim()).filter(Boolean).slice(0,20),request_key:key.current})
        setState(stateSchema.parse(result));key.current=null
      } catch(e) {setError(errorText(e))} finally {setBusy(false)}
    }}>
      <label>{t('Feature')} <select disabled={pending} value={feature} onChange={e=>{setFeature(e.target.value);key.current=null}}>
        {features.map(f=><option key={f} value={f}>{t(f)}</option>)}</select></label>
      <label className="block">{t('Title')}<input className="block w-full border p-2" disabled={pending} maxLength={255} value={title} onChange={e=>{setTitle(e.target.value);key.current=null}} /></label>
      <label className="block">{t('Draft inputs / redacted text')}<textarea className="block w-full border p-2" disabled={pending} maxLength={12000} value={text} onChange={e=>{setText(e.target.value);key.current=null}} /></label>
      <label className="block">{t('Requirements (one per line)')}<textarea className="block w-full border p-2" disabled={pending} value={requirements} onChange={e=>{setRequirements(e.target.value);key.current=null}} /></label>
      <button className="rounded border px-3 py-2" disabled={pending}>{t('Generate draft')}</button>
    </form>
    {error && <p role="alert">{error}</p>}
    {state && <p aria-live="polite">{t(state.status)}</p>}
    {state?.status==='succeeded' && <pre className="whitespace-pre-wrap break-words">{JSON.stringify(state.result,null,2)}</pre>}
  </section>
}
