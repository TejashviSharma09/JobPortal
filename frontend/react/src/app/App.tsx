import { createBrowserRouter, RouterProvider } from 'react-router'
import { QueryClientProvider } from '@tanstack/react-query'
import { Provider } from 'react-redux'
import { appRoutes } from './router/routes'
import { createQueryClient } from './queryClient'
import { store } from './store/store'
import { SessionProvider } from '@/features/auth/SessionProvider'
import '@/features/i18n/config'

const router = createBrowserRouter(appRoutes)
const queryClient = createQueryClient()
export function App() {
  return (
    <Provider store={store}>
      <QueryClientProvider client={queryClient}>
        <SessionProvider>
          <RouterProvider router={router} />
        </SessionProvider>
      </QueryClientProvider>
    </Provider>
  )
}
