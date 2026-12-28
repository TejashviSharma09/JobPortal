import { cpSync, existsSync } from 'node:fs'

// Next's standalone server does not copy static or public assets itself.
cpSync('.next/static', '.next/standalone/.next/static', { recursive: true })
if (existsSync('public')) cpSync('public', '.next/standalone/public', { recursive: true })
