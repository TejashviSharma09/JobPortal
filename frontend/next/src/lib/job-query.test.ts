import { test } from 'node:test'
import assert from 'node:assert/strict'
import { apiJobQuery, jobsHref, parseJobQuery, publicId } from './job-query'

test('maps URL filters to Laravel query and preserves filters during pagination', () => {
  const query = parseJobQuery({ q: ' React ', location: 'Jaipur', arrangement: 'remote', skill: 'PHP', sort: 'title', page: '2' })
  assert.equal(apiJobQuery(query).get('search'), 'React')
  assert.equal(apiJobQuery(query).get('work_arrangement'), 'remote')
  assert.equal(apiJobQuery(query).get('skill_name'), 'PHP')
  assert.equal(jobsHref(query, 3), '/jobs?q=React&location=Jaipur&skill=PHP&arrangement=remote&sort=title&page=3')
})
test('rejects invalid IDs, caps user input and normalizes invalid filters', () => {
  for (const invalid of ['0', '-1', '12e1', '01', '9007199254740992', '12/34']) assert.equal(publicId(invalid), null)
  assert.equal(publicId('42'), 42)
  const query = parseJobQuery({ q: 'a'.repeat(300), page: '9999999999', arrangement: 'invalid', sort: 'invalid' })
  assert.equal(query.q.length, 200)
  assert.equal(query.page, 1)
  assert.equal(query.arrangement, '')
  assert.equal(query.sort, 'newest')
})
