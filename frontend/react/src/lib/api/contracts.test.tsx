import { describe, expect, it } from 'vitest'
import { jobsSchema, sessionSchema } from './contracts'
import { store, selectCompany, toggleApplication, clearSelection } from '@/app/store/store'
describe('API contract and global selection', () => {
  it('rejects malformed pagination and unrecognized roles', () => {
    expect(
      jobsSchema.safeParse({ data: [], meta: { current_page: '1', last_page: 1, total: 0 } })
        .success,
    ).toBe(false)
    expect(
      sessionSchema.safeParse({
        data: { id: 1, name: 'A', email: 'a@example.com', roles: ['owner'] },
      }).success,
    ).toBe(false)
  })
  it('clears previous tenant selection on tenant change and logout', () => {
    store.dispatch(selectCompany(1))
    store.dispatch(toggleApplication(9))
    expect(store.getState().recruitment.selected).toEqual([9])
    store.dispatch(selectCompany(2))
    expect(store.getState().recruitment.selected).toEqual([])
    store.dispatch(clearSelection())
    expect(store.getState().recruitment.companyId).toBeNull()
  })
})
