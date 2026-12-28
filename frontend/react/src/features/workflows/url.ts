export function safeHttps(value: string | null) {
  try {
    if (!value) return undefined
    const u = new URL(value)
    return u.protocol === 'https:' && !u.username && !u.password && !u.port ? u.href : undefined
  } catch {
    return undefined
  }
}
