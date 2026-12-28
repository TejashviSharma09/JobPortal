// Keep route names independent from router APIs; reuse the public URL contract in Next.js later.
export const paths = {
  jobs: '/jobs',
  job: (id: number) => `/jobs/${id}`,
  login: '/login',
  register: '/register',
  candidate: '/candidate',
  recruiter: '/recruiter',
  admin: '/admin',
} as const
