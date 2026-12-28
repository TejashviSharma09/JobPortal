import { useOutletContext } from 'react-router'
import type { useSavedJobs } from './useSavedJobs'

export function useJobDemoState() {
  return useOutletContext<ReturnType<typeof useSavedJobs>>()
}
