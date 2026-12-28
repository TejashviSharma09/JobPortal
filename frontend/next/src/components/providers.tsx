'use client'
import { useState, type ReactNode } from 'react'
import { Provider } from 'react-redux'
import { QueryClientProvider } from '@tanstack/react-query'
import { createQueryClient } from '@/app/queryClient'
import { createStore } from '@/app/store/store'
import { SessionProvider } from '@/features/auth/SessionProvider'
import '@/features/i18n/config'

export function Providers({ children }: { children: ReactNode }) {
 const [client] = useState(createQueryClient)
 const [store] = useState(createStore)
 return <QueryClientProvider client={client}><Provider store={store}><SessionProvider>{children}</SessionProvider></Provider></QueryClientProvider>
}
