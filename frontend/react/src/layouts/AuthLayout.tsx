import { Outlet } from 'react-router'
import { Card, CardContent } from '@/components/ui/card'

export function AuthLayout() {
  return (
    <Card className="mx-auto max-w-md">
      <CardContent>
        <Outlet />
      </CardContent>
    </Card>
  )
}
