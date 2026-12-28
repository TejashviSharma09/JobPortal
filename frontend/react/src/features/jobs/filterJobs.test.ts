import { test } from 'node:test'
import assert from 'node:assert/strict'
import { filterJobs } from './filterJobs.ts'
import type { JobCardModel } from './types.ts'

const jobs: readonly JobCardModel[] = Object.freeze([
  {
    id: 1,
    title: 'Backend Engineer',
    company: 'Example',
    location: 'Jaipur',
    arrangement: 'Hybrid',
  },
  { id: 2, title: 'React Developer', company: 'Example', location: 'India', arrangement: 'Remote' },
])

test('empty query returns all jobs', () => assert.equal(filterJobs(jobs, '', 'All').length, 2))
test('search ignores case and whitespace', () =>
  assert.deepEqual(
    filterJobs(jobs, '  JAIPUR ', 'All').map((job) => job.id),
    [1],
  ))
test('search and arrangement combine', () =>
  assert.deepEqual(filterJobs(jobs, 'engineer', 'Remote'), []))
test('filter does not mutate input', () => {
  filterJobs(jobs, '', 'Remote')
  assert.equal(jobs.length, 2)
})
