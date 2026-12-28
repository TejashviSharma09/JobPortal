import { Link } from 'react-router'
import { paths } from '@/app/router/paths'

export function LoginPage() {
  return (
    <div className="space-y-3">
      <h1 className="text-2xl font-bold">Sign in</h1>
      <p className="text-sm text-muted-foreground">
        React authentication is not connected yet. Use the existing Blade client to sign in until
        Task 5.
      </p>
      <Link to={paths.register} className="text-sm text-primary underline">
        Registration information
      </Link>
    </div>
  )
}

export function RegisterPage() {
  return (
    <div className="space-y-3">
      <h1 className="text-2xl font-bold">Register</h1>
      <p className="text-sm text-muted-foreground">
        Account registration will be connected to Laravel in Task 5. No credentials are collected
        here.
      </p>
      <Link to={paths.login} className="text-sm text-primary underline">
        Back to sign in
      </Link>
    </div>
  )
}
