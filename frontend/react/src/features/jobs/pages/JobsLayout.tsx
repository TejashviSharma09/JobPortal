import { Outlet } from 'react-router'
import { useSavedJobs } from '../hooks/useSavedJobs'

export function JobsLayout() {
  // A single demo state instance survives list/detail navigation.
  return <Outlet context={useSavedJobs()} />
}
