import { render } from '@testing-library/react'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { appRoutes } from '@/app/router/routes'
import { anonymousSession, SessionContext, type Session } from '@/features/auth/session'

export function renderRouter(entry = '/jobs', session: Session = anonymousSession) {
  const router = createMemoryRouter(appRoutes, { initialEntries: [entry] })
  const result = render(
    <SessionContext.Provider value={session}>
      <RouterProvider router={router} />
    </SessionContext.Provider>,
  )
  return { router, ...result }
}
