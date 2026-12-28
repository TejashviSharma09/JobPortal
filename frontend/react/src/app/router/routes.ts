import { redirect, type RouteObject } from 'react-router'
import { SiteLayout } from '@/layouts/SiteLayout'
import { AuthLayout } from '@/layouts/AuthLayout'
import { DashboardLayout } from '@/layouts/DashboardLayout'
import { JobsLayout } from '@/features/jobs/pages/JobsLayout'
import { AdminGuard, CandidateGuard, RecruiterGuard } from './RequireRole'
import { NotFoundPage, RouteErrorBoundary, RouteLoading } from './RouteErrorBoundary'
import { paths } from './paths'

export const appRoutes: RouteObject[] = [
  {
    path: '/',
    Component: SiteLayout,
    ErrorBoundary: RouteErrorBoundary,
    HydrateFallback: RouteLoading,
    children: [
      { index: true, loader: () => redirect(paths.jobs), Component: RouteLoading },
      {
        path: 'jobs',
        Component: JobsLayout,
        children: [
          {
            index: true,
            lazy: async () => ({
              Component: (await import('@/features/jobs/pages/JobExplorerPage')).JobExplorerPage,
            }),
          },
          {
            path: ':jobId',
            ErrorBoundary: RouteErrorBoundary,
            lazy: async () => {
              const [page, data] = await Promise.all([
                import('@/features/jobs/pages/JobDetailPage'),
                import('@/features/jobs/pages/jobDetailLoader'),
              ])
              return { Component: page.JobDetailPage, loader: data.jobDetailLoader }
            },
          },
        ],
      },
      {
        Component: AuthLayout,
        children: [
          {
            path: 'login',
            lazy: async () => ({
              Component: (await import('@/features/auth/pages/AuthPages')).LoginPage,
            }),
          },
          {
            path: 'register',
            lazy: async () => ({
              Component: (await import('@/features/auth/pages/AuthPages')).RegisterPage,
            }),
          },
        ],
      },
      {
        path: 'candidate',
        Component: CandidateGuard,
        children: [
          {
            Component: DashboardLayout,
            children: [
              {
                index: true,
                lazy: async () => ({
                  Component: (await import('@/features/dashboard/pages/DashboardPages'))
                    .CandidateDashboard,
                }),
              },
            ],
          },
        ],
      },
      {
        path: 'recruiter',
        Component: RecruiterGuard,
        children: [
          {
            Component: DashboardLayout,
            children: [
              {
                index: true,
                lazy: async () => ({
                  Component: (await import('@/features/dashboard/pages/DashboardPages'))
                    .RecruiterDashboard,
                }),
              },
            ],
          },
        ],
      },
      {
        path: 'admin',
        Component: AdminGuard,
        children: [
          {
            Component: DashboardLayout,
            children: [
              {
                index: true,
                lazy: async () => ({
                  Component: (await import('@/features/dashboard/pages/DashboardPages'))
                    .AdminDashboard,
                }),
              },
            ],
          },
        ],
      },
      {
        path: 'companies/:companyId',
        lazy: async () => ({
          Component: (await import('@/features/jobs/pages/CompanyPage')).CompanyPage,
        }),
      },
      { path: '*', Component: NotFoundPage },
    ],
  },
]
