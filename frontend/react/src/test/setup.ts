import '@testing-library/jest-dom/vitest'
import { cleanup } from '@testing-library/react'
import { afterEach, vi } from 'vitest'
import { transferableAbortController } from 'node:util'
import { api } from '@/lib/api/client'

// Unit/UI tests never contact the development server.
api.defaults.adapter = async (config) => {
  if (config.url === '/spa-auth/providers')
    return { data: { data: [] }, status: 200, statusText: 'OK', headers: {}, config }
  throw new Error('Unmocked API request in UI test')
}

// jsdom supplies a DOM AbortSignal while Request/Response come from Node's
// native fetch. Use the same native realm for data-router request cancellation.
const nativeController = transferableAbortController()
vi.stubGlobal('AbortController', nativeController.constructor)
vi.stubGlobal('AbortSignal', nativeController.signal.constructor)

afterEach(cleanup)
