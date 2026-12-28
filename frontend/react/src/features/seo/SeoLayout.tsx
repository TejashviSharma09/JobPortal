import { useEffect, useRef } from 'react'
import { useLocation, useNavigate } from 'react-router'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { SiteLayout } from '@/layouts/SiteLayout'
import { applyMetadata, fetchSeo, privateMetadata, publicPath } from './metadata'

export function SeoLayout() {
  const { pathname, search } = useLocation()
  const navigate = useNavigate()
  const { i18n } = useTranslation()
  const path = pathname.replace(/\/$/, '') || '/'
  const isPublic = publicPath(path)
  const filtered = (path === '/jobs' || path === '/hi/jobs') && search !== ''
  const locale = path === '/hi/jobs' ? 'hi' : 'en'
  const initialPath = useRef(path + search)
  const navigated = useRef(false)
  const seo = useQuery({
    queryKey: ['public-seo', path, filtered],
    queryFn: ({ signal }) => fetchSeo(path, filtered, signal),
    enabled: isPublic,
    staleTime: 0,
    retry: false,
  })

  useEffect(() => {
    if (path !== '/hi/jobs' && path !== '/jobs') return
    const syncUrl = (language: string) => {
      if (language !== locale && ['en', 'hi'].includes(language)) {
        void navigate({ pathname: language === 'hi' ? '/hi/jobs' : '/jobs', search })
      }
    }
    // Route wins on direct entry/back navigation; the existing language
    // selector publishes languageChanged and navigates on user selection.
    void i18n.changeLanguage(locale)
    i18n.on('languageChanged', syncUrl)
    return () => {
      i18n.off('languageChanged', syncUrl)
    }
  }, [path, search, locale, i18n, navigate])

  useEffect(() => {
    if (initialPath.current !== path + search) navigated.current = true
    // Preserve valid first-response metadata while the API loads. On SPA
    // navigation clear stale job JSON-LD immediately; fail closed on errors.
    if (isPublic && seo.data && !seo.isError) applyMetadata(seo.data.data)
    else if (
      !isPublic ||
      seo.isError ||
      navigated.current ||
      !document.head.querySelector('[data-seo]')
    ) {
      applyMetadata(privateMetadata(isPublic ? locale : i18n.language === 'hi' ? 'hi' : 'en'))
    }
  }, [path, search, isPublic, seo.data, seo.isError, locale, i18n.language])

  return <SiteLayout />
}
