import { useState } from 'react'

// Task 1 only: ephemeral state, not persisted to the backend.
export function useSavedJobs() {
  const [ids, setIds] = useState<readonly number[]>([])
  function toggle(id: number) {
    setIds((previous) =>
      previous.includes(id) ? previous.filter((value) => value !== id) : [...previous, id],
    )
  }
  return { ids, toggle }
}
