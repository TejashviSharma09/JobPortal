'use client'
import { useContext, useState } from 'react'
import Link from 'next/link'
import { useDispatch } from 'react-redux'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { SessionContext } from '@/features/auth/session'
import { write, errorText } from '@/lib/api/client'
import { clearSelection } from '@/app/store/store'

export default function AccountNav() {
 const session = useContext(SessionContext)
 const { t, i18n } = useTranslation()
 const qc = useQueryClient()
 const dispatch = useDispatch()
 const [error,setError]=useState('')
 const [busy,setBusy]=useState(false)
 async function logout() {
  setBusy(true)
  try {
   await write('delete','/spa-auth/logout'); await qc.cancelQueries(); qc.clear(); dispatch(clearSelection())
   // Discard the complete authenticated client tree and route cache.
   // eslint-disable-next-line @next/next/no-location-assign-relative-destination
   window.location.assign('/jobs')
  }
  catch(e) {setError(errorText(e));setBusy(false)}
 }
 return <div className="flex flex-wrap gap-3 items-center text-sm">
  {session.status === 'authenticated' && session.roles.map(role=><Link key={role} href={'/'+role}>{t(role)}</Link>)}
  {session.status === 'unverified' && <Link href="/verify-email">{t('Verify your email')}</Link>}
  {session.status === 'anonymous' && <Link href="/login">{t('login')}</Link>}
  {session.status === 'unavailable' && <span role="status">Session unavailable</span>}
  {(session.status === 'authenticated'||session.status === 'unverified') && <button disabled={busy} onClick={()=>void logout()}>{t('Sign out')}</button>}
  <label>{t('language')}{' '}<select value={i18n.language} onChange={e=>{
   const locale=e.target.value; void i18n.changeLanguage(locale); localStorage.setItem('jobportal:locale',locale); document.documentElement.lang=locale
   void write('post','/spa-auth/locale',{locale,timezone:Intl.DateTimeFormat().resolvedOptions().timeZone}).catch(e=>setError(errorText(e)))
  }}><option value="en">English</option><option value="hi">हिन्दी</option></select></label>
  {error && <span role="alert">{error}</span>}
 </div>
}
