import { useContext, useEffect } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { SessionContext } from '@/features/auth/session'
import { api } from '@/lib/api/client'

export function useRecruitmentEcho(companyId?: number | null) {
  const context = useContext(SessionContext)
  const userId = context.status === 'authenticated' ? context.user?.id : undefined
  const qc = useQueryClient()
  useEffect(() => {
    const key = process.env.NEXT_PUBLIC_REVERB_APP_KEY
    if (!key || !userId) return
    const scheme = process.env.NEXT_PUBLIC_REVERB_SCHEME || window.location.protocol.slice(0, -1)
    const port = Number(process.env.NEXT_PUBLIC_REVERB_PORT || (scheme === 'https' ? 443 : 8080))
    let active = true
    let timer: ReturnType<typeof setTimeout> | undefined
    const echo = new Echo({
      broadcaster: 'reverb',
      key,
      wsHost: process.env.NEXT_PUBLIC_REVERB_HOST || window.location.hostname,
      wsPort: port,
      wssPort: port,
      forceTLS: scheme === 'https',
      enabledTransports: ['ws', 'wss'],
      Pusher,
      authorizer: (channel) => ({
        authorize: async (socketId, callback) => {
          try {
            await api.get('/sanctum/csrf-cookie')
            const result = await api.post('/broadcasting/auth', {
              socket_id: socketId,
              channel_name: channel.name,
            })
            if (active) callback(null, result.data)
          } catch {
            if (active) callback(new Error('Channel authorization failed'), null)
          }
        },
      }),
    })
    const refresh = () => {
      clearTimeout(timer)
      timer = setTimeout(() => void qc.invalidateQueries({ queryKey: ['private', userId] }), 500)
    }
    echo.private('users.' + userId + '.applications').listen('.recruitment.refresh', refresh)
    if (companyId)
      echo
        .private('companies.' + companyId + '.recruitment')
        .listen('.recruitment.refresh', refresh)
    return () => {
      active = false
      clearTimeout(timer)
      echo.disconnect()
    }
  }, [companyId, userId, qc])
}
