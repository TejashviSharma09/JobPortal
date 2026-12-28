import { afterEach, describe, expect, it } from 'vitest'
import { applyMetadata, privateMetadata, publicPath, seoSchema } from './metadata'

afterEach(() => document.head.querySelectorAll('[data-seo]').forEach((node) => node.remove()))

describe('public SEO metadata', () => {
  it('replaces initial HTML metadata without duplicates or stale structured data', () => {
    const initial = privateMetadata()
    const job = {
      ...initial,
      title: 'Engineer | JobPortal',
      canonical: 'https://jobs.example.test/jobs/1',
      robots: 'index,follow' as const,
      structured_data: [{ '@type': 'JobPosting' }],
    }
    applyMetadata(job)
    applyMetadata(job)
    expect(document.title).toBe(job.title)
    expect(document.querySelectorAll('link[rel=canonical]')).toHaveLength(1)
    expect(document.querySelectorAll('script[type="application/ld+json"]')).toHaveLength(1)
    applyMetadata(initial)
    expect(document.querySelector('link[rel=canonical]')).toBeNull()
    expect(document.querySelector('script[type="application/ld+json"]')).toBeNull()
    expect(document.querySelector('meta[name=robots]')?.getAttribute('content')).toBe(
      'noindex,nofollow',
    )
  })

  it('only requests SEO for supported public paths and validates the contract', () => {
    expect(publicPath('/jobs/42')).toBe(true)
    expect(publicPath('/hi/jobs')).toBe(true)
    expect(publicPath('/companies/5')).toBe(true)
    expect(publicPath('/recruiter')).toBe(false)
    expect(publicPath('/jobs/invalid')).toBe(false)
    expect(seoSchema.safeParse({ ...privateMetadata(), robots: 'invalid' }).success).toBe(false)
  })
})
