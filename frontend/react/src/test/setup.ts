import '@testing-library/jest-dom/vitest'
import { cleanup } from '@testing-library/react'
import { afterEach, vi } from 'vitest'
import { transferableAbortController } from 'node:util'

// jsdom supplies a DOM AbortSignal while Request/Response come from Node's
// native fetch. Use the same native realm for data-router request cancellation.
const nativeController = transferableAbortController()
vi.stubGlobal('AbortController', nativeController.constructor)
vi.stubGlobal('AbortSignal', nativeController.signal.constructor)

afterEach(cleanup)
