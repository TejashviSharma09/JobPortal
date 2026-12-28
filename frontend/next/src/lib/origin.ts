export function parseOrigin(raw: string): URL {
  const url = new URL(raw)
  if (!['http:', 'https:'].includes(url.protocol) || url.username || url.password ||
      url.pathname !== '/' || url.search || url.hash) {
    throw new Error('Configure an absolute HTTP(S) origin without credentials or a path.')
  }
  return url
}
