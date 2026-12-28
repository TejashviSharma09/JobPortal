export type SearchParams = Record<string, string | string[] | undefined>

const first = (value: string | string[] | undefined) => Array.isArray(value) ? value[0] ?? '' : value ?? ''
const bounded = (value: string | string[] | undefined, limit: number) => first(value).trim().slice(0, limit)

export function parseJobQuery(params: SearchParams) {
  const q = bounded(params.q, 200)
  const location = bounded(params.location, 100)
  const skill = bounded(params.skill, 100)
  const rawArrangement = first(params.arrangement)
  const arrangement = ['remote', 'hybrid', 'onsite'].includes(rawArrangement) ? rawArrangement : ''
  const rawSort = first(params.sort)
  const sort = ['oldest', 'title'].includes(rawSort) ? rawSort : 'newest'
  const rawPage = first(params.page)
  const page = /^\d+$/.test(rawPage) && +rawPage >= 1 && +rawPage <= 10000 ? +rawPage : 1
  return { q, location, skill, arrangement, sort, page }
}

export type JobQuery = ReturnType<typeof parseJobQuery>

export function apiJobQuery(query: JobQuery): URLSearchParams {
  const params = new URLSearchParams({ page: String(query.page), per_page: '15', sort: query.sort })
  if (query.q) params.set('search', query.q)
  if (query.location) params.set('location', query.location)
  if (query.skill) params.set('skill_name', query.skill)
  if (query.arrangement) params.set('work_arrangement', query.arrangement)
  return params
}

export function jobsHref(query: JobQuery, page: number): string {
  const params = new URLSearchParams()
  for (const key of ['q', 'location', 'skill', 'arrangement', 'sort'] as const) {
    if (query[key] && !(key === 'sort' && query[key] === 'newest')) params.set(key, query[key])
  }
  if (page > 1) params.set('page', String(page))
  return '/jobs' + (params.size ? '?' + params.toString() : '')
}

export function publicId(raw: string): number | null {
  if (!/^[1-9]\d*$/.test(raw)) return null
  const id = Number(raw)
  return Number.isSafeInteger(id) ? id : null
}
