import type { Metadata } from 'next'
import Link from 'next/link'
import './globals.css'
import { Providers } from '@/components/providers'
import { AccountNav } from '@/components/client-islands'

export const metadata: Metadata = {
  title: { default: 'JobPortal', template: '%s | JobPortal' },
  description: 'Explore jobs and career opportunities.',
  // This independent frontend is not the selected canonical public host.
  robots: { index: false, follow: false },
}

export default function RootLayout({ children }: Readonly<{ children: React.ReactNode }>) {
  return (
    <html lang="en" suppressHydrationWarning>
      <body><Providers>
        <a href="#main" className="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-10 focus:rounded focus:bg-white focus:p-3">
          Skip to content
        </a>
        <header className="border-b border-slate-200 bg-white">
          <nav className="mx-auto flex max-w-5xl items-center justify-between gap-4 px-5 py-5" aria-label="Main navigation">
            <Link href="/jobs" className="text-xl font-bold text-blue-800">JobPortal</Link>
            <Link href="/jobs" className="rounded px-2 py-1 text-sm font-semibold text-slate-700 hover:text-blue-800">Explore jobs</Link>
          <AccountNav /></nav>
        </header>
        <main id="main" className="mx-auto max-w-5xl px-5 py-9">{children}</main>
      </Providers></body>
    </html>
  )
}
