import { act, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { renderRouter } from '@/test/renderRouter'
import { createMemoryRouter, RouterProvider } from 'react-router'
import { RouteErrorBoundary, RouteLoading } from './RouteErrorBoundary'

describe('public routes', () => {
  it('redirects root to the job listing', async () => {
    const { router } = renderRouter('/')
    expect(await screen.findByRole('heading', { name: 'Explore jobs' })).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/jobs')
  })

  it('restores deep-linked search and filter state and navigates to job detail', async () => {
    const user = userEvent.setup()
    const { router } = renderRouter('/jobs?q=React&arrangement=Remote')
    const link = await screen.findByRole('link', { name: 'React Developer' })
    expect(screen.queryByRole('link', { name: 'Backend Engineer' })).not.toBeInTheDocument()
    await user.click(link)
    expect(
      await screen.findByRole('heading', { name: 'React Developer', level: 1 }),
    ).toBeInTheDocument()
    expect(router.state.location.pathname).toBe('/jobs/2')
    await user.click(screen.getByRole('button', { name: 'Save job' }))
    await user.click(screen.getByRole('link', { name: 'Back to job listings' }))
    expect(await screen.findByRole('searchbox', { name: 'Search jobs' })).toHaveValue('React')
    expect(screen.getByRole('button', { name: 'Remote' })).toHaveAttribute('aria-pressed', 'true')
    expect(screen.getByRole('status')).toHaveTextContent('1 saved')
  })

  it('restores a previous filter with browser back navigation', async () => {
    const user = userEvent.setup()
    const { router } = renderRouter('/jobs?arrangement=Remote')
    await screen.findByRole('heading', { name: 'Explore jobs' })
    await user.click(screen.getByRole('button', { name: 'Hybrid' }))
    expect(router.state.location.search).toContain('arrangement=Hybrid')
    await act(async () => {
      await router.navigate(-1)
    })
    expect(screen.getByRole('button', { name: 'Remote' })).toHaveAttribute('aria-pressed', 'true')
  })

  it.each(['/jobs/999', '/jobs/not-a-number', '/unrecognized'])(
    'shows not-found for %s',
    async (entry) => {
      renderRouter(entry)
      expect(await screen.findByRole('heading', { name: 'Page not found' })).toBeInTheDocument()
      expect(screen.getByRole('link', { name: 'Browse jobs' })).toHaveAttribute('href', '/jobs')
    },
  )
})

describe('access guards (injected session only)', () => {
  it.each(['/candidate', '/recruiter', '/admin'])(
    'redirects unauthenticated visitors from %s',
    async (entry) => {
      const { router } = renderRouter(entry)
      expect(await screen.findByRole('heading', { name: 'Sign in' })).toBeInTheDocument()
      expect(router.state.location.pathname).toBe('/login')
      expect(router.state.location.state).toEqual({ returnTo: entry })
      expect(screen.queryByRole('region', { name: 'Dashboard content' })).not.toBeInTheDocument()
    },
  )

  it('denies the wrong role', async () => {
    renderRouter('/admin', { status: 'authenticated', roles: ['candidate'] })
    expect(await screen.findByRole('heading', { name: 'Access denied' })).toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: 'Admin dashboard' })).not.toBeInTheDocument()
  })

  it.each([
    ['candidate', 'Candidate dashboard'],
    ['recruiter', 'Recruiter dashboard'],
    ['admin', 'Admin dashboard'],
  ] as const)('renders the nested layout for %s', async (role, heading) => {
    renderRouter('/' + role, { status: 'authenticated', roles: [role] })
    expect(await screen.findByRole('heading', { name: heading })).toBeInTheDocument()
    expect(screen.getByRole('navigation', { name: 'Dashboard navigation' })).toBeInTheDocument()
  })

  it('fails closed when session verification is unavailable', async () => {
    renderRouter('/candidate', { status: 'unavailable' })
    expect(await screen.findByRole('heading', { name: 'Session unavailable' })).toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: 'Candidate dashboard' })).not.toBeInTheDocument()
  })
})

describe('route error and pending states', () => {
  it('does not expose internal loader errors', async () => {
    const router = createMemoryRouter([
      {
        path: '/',
        loader: () => {
          throw new Error('private internal error details')
        },
        Component: RouteLoading,
        ErrorBoundary: RouteErrorBoundary,
        HydrateFallback: RouteLoading,
      },
    ])
    render(<RouterProvider router={router} />)
    expect(await screen.findByRole('heading', { name: 'Something went wrong' })).toBeInTheDocument()
    expect(screen.queryByText('private internal error details')).not.toBeInTheDocument()
  })

  it('does not render the dashboard while verification is pending', async () => {
    renderRouter('/candidate', { status: 'loading' })
    expect(await screen.findByText('Checking session…')).toBeInTheDocument()
    expect(screen.queryByRole('heading', { name: 'Candidate dashboard' })).not.toBeInTheDocument()
  })
})
