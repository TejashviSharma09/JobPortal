import { describe, it, expect } from 'vitest'
import { bulkPlan } from './bulk'
import { safeHttps } from './url'
import { hi } from '@/features/i18n/hi'
describe('recruiter and checkout safety', () => {
  const r1 = { id: 1, job_id: 2, status: 'applied', transitions: ['under_review', 'rejected'] }
  const r2 = { id: 2, job_id: 2, status: 'under_review', transitions: ['shortlisted', 'rejected'] }
  it('intersects valid transitions only for a single job', () => {
    expect(bulkPlan([r1, r2], [1, 2]).targets).toEqual(['rejected'])
    expect(bulkPlan([r1, { ...r2, job_id: 3 }], [1, 2]).targets).toEqual([])
    expect(bulkPlan([r1], [1, 3]).targets).toEqual([])
  })
  it('rejects non-HTTPS and credential-bearing URLs', () => {
    expect(safeHttps('javascript:alert(1)')).toBeUndefined()
    expect(safeHttps('https://user@example.com')).toBeUndefined()
    expect(safeHttps('https://example.com:444')).toBeUndefined()
    expect(safeHttps('https://checkout.example.com/pay')).toBe('https://checkout.example.com/pay')
  })
  it('ships Hindi labels for workflow controls', () => {
    for (const key of [
      'Save job',
      'Bulk update',
      'Confirm password',
      'Payment status',
      'Job moderation',
    ])
      expect(hi[key]).toBeTruthy()
  })
})
