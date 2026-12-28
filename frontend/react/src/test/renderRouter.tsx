import { vi } from 'vitest'
import { render } from '@testing-library/react'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { Provider } from 'react-redux'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { store, clearSelection } from '@/app/store/store'
import { appRoutes } from '@/app/router/routes'
import { anonymousSession, SessionContext, type Session } from '@/features/auth/session'
import '@/features/i18n/config'

vi.mock('@/features/seo/metadata', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/features/seo/metadata')>()
  return {
    ...actual,
    fetchSeo: vi.fn(async (path: string) => ({
      data: {
        ...actual.privateMetadata(path === '/hi/jobs' ? 'hi' : 'en'),
        title: 'JobPortal — ' + path,
      },
    })),
  }
})

export function renderRouter(entry = '/jobs', session: Session = anonymousSession) {
  const router = createMemoryRouter(appRoutes, { initialEntries: [entry] })
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: 0 } } })
  store.dispatch(clearSelection())
  const result = render(
    <Provider store={store}>
      <QueryClientProvider client={client}>
        <SessionContext.Provider value={session}>
          <RouterProvider router={router} />
        </SessionContext.Provider>
      </QueryClientProvider>
    </Provider>,
  )
  return { router, ...result }
}
