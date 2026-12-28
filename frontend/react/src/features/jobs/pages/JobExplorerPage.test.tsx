import { screen, within, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { renderRouter } from '@/test/renderRouter'
vi.mock('@/features/jobs/api/jobs', () => import('@/test/mockJobs'))

describe('JobExplorerPage', () => {
  it('searches and filters API-backed listings, then resets', async () => {
    const user = userEvent.setup()
    renderRouter()
    const results = await screen.findByRole('region', { name: 'Job results' })
    expect(within(results).getAllByRole('article')).toHaveLength(2)
    await user.type(screen.getByRole('searchbox', { name: 'Search jobs' }), 'React')
    await waitFor(() => expect(screen.queryByText('Backend Engineer')).not.toBeInTheDocument())
    await user.selectOptions(screen.getByRole('combobox', { name: 'Work arrangement' }), 'hybrid')
    expect(await screen.findByText('No matching jobs.')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Reset filters' }))
    expect(await screen.findByText('Backend Engineer')).toBeInTheDocument()
    expect(screen.getByRole('combobox', { name: 'Work arrangement' })).toHaveValue('')
  })
  it('toggles compact view without altering search', async () => {
    const user = userEvent.setup()
    renderRouter('/jobs?q=React')
    await screen.findByText('React Developer')
    const toggle = screen.getByRole('button', { name: 'Compact view' })
    await user.click(toggle)
    expect(toggle).toHaveAttribute('aria-pressed', 'true')
    expect(screen.getByRole('searchbox')).toHaveValue('React')
  })
})
