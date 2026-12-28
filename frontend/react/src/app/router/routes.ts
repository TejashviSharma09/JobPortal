import { redirect, type RouteObject } from 'react-router'
import { SeoLayout } from '@/features/seo/SeoLayout'
import { AuthLayout } from '@/layouts/AuthLayout'
import { DashboardLayout } from '@/layouts/DashboardLayout'
import { JobsLayout } from '@/features/jobs/pages/JobsLayout'
import { AdminGuard, CandidateGuard, RecruiterGuard } from './RequireRole'
import { NotFoundPage, RouteErrorBoundary, RouteLoading } from './RouteErrorBoundary'
import { paths } from './paths'

export const appRoutes: RouteObject[] = [
  {
    path: '/',
    Component: SeoLayout,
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
        path: 'hi/jobs',
        Component: JobsLayout,
        children: [
          {
            index: true,
            lazy: async () => ({
              Component: (await import('@/features/jobs/pages/JobExplorerPage')).JobExplorerPage,
            }),
          },
        ],
      },
      {
        path: 'jobs/:jobId/:slug',
        loader: ({ params }) => redirect('/jobs/' + params.jobId),
      },
      {
        Component: AuthLayout,
        children: [
          {
            path: 'social-signup',
            lazy: async () => ({
              Component: (await import('@/features/auth/pages/NativeAuthPages')).SocialSignupPage,
            }),
          },
          {
            path: 'forgot-password',
            lazy: async () => ({
              Component: (await import('@/features/auth/pages/NativeAuthPages')).ForgotPasswordPage,
            }),
          },
          {
            path: 'reset-password',
            lazy: async () => ({
              Component: (await import('@/features/auth/pages/NativeAuthPages')).ResetPasswordPage,
            }),
          },
          {
            path: 'verify-email',
            lazy: async () => ({
              Component: (await import('@/features/auth/pages/NativeAuthPages')).VerifyEmailPage,
            }),
          },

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
              {
                path: 'details',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/CandidateWorkflows'))
                    .CandidateDetailsPage,
                }),
              },
              {
                path: 'applications/:applicationId',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/CandidateWorkflows'))
                    .ApplicationHistoryPage,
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
              {
                path: 'jobs/new',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/RecruiterWorkflows'))
                    .RecruiterJobPage,
                }),
              },
              {
                path: 'jobs/:jobId',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/RecruiterWorkflows'))
                    .RecruiterJobPage,
                }),
              },
              {
                path: 'companies/:companyId',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/RecruiterWorkflows'))
                    .CompanyManagePage,
                }),
              },
              {
                path: 'applications/:applicationId',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/AdminReviewWorkflows'))
                    .ApplicationReviewPage,
                }),
              },
              {
                path: 'checkout/:jobId',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/PaymentWorkflows')).CheckoutPage,
                }),
              },
              {
                path: 'payments/:orderId',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/PaymentWorkflows'))
                    .PaymentStatusPage,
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
              {
                path: 'moderation/:section',
                lazy: async () => ({
                  Component: (await import('@/features/workflows/AdminReviewWorkflows'))
                    .AdminModerationPage,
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
