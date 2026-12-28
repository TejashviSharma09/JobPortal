import { screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it } from 'vitest'
import { renderRouter } from '@/test/renderRouter'

describe('JobExplorerPage', () => {
  it('searches and filters listings, then resets', async () => {
    const user = userEvent.setup()
    renderRouter()
    await screen.findByRole('heading', { name: 'Explore jobs' })
    const results = screen.getByRole('region', { name: 'Sample job results' })
    expect(within(results).getAllByRole('article')).toHaveLength(3)
    await user.type(screen.getByRole('searchbox', { name: 'Search jobs' }), 'React')
    expect(within(results).getAllByRole('article')).toHaveLength(1)
    await user.click(screen.getByRole('button', { name: 'Hybrid' }))
    expect(screen.getByText('No matching jobs.')).toBeInTheDocument()
    await user.click(screen.getByRole('button', { name: 'Show all jobs' }))
    expect(within(results).getAllByRole('article')).toHaveLength(3)
    expect(screen.getByRole('button', { name: 'All' })).toHaveAttribute('aria-pressed', 'true')
  })

  it('toggles demo saved jobs and retains selection across filters', async () => {
    const user = userEvent.setup()
    renderRouter()
    await screen.findByRole('heading', { name: 'Explore jobs' })
    const save = screen.getByRole('button', { name: 'Save Backend Engineer in this demo' })
    await user.click(save)
    expect(screen.getByRole('status')).toHaveTextContent('1 saved')
    await user.click(screen.getByRole('button', { name: 'Remote' }))
    await user.click(screen.getByRole('button', { name: 'All' }))
    const remove = screen.getByRole('button', {
      name: 'Remove Backend Engineer from sample saved jobs',
    })
    expect(remove).toHaveAttribute('aria-pressed', 'true')
    await user.click(remove)
    expect(screen.getByRole('status')).toHaveTextContent('0 saved')
  })
})
