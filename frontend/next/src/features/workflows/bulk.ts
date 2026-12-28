export type BulkRow = { id: number; job_id: number; status: string; transitions: string[] }
export function bulkPlan(rows: BulkRow[], selection: number[]) {
  const picked = rows.filter((row) => selection.includes(row.id))
  const jobId = picked[0]?.job_id
  const singleJob =
    !!jobId &&
    picked.length > 0 &&
    picked.length === selection.length &&
    picked.length <= 50 &&
    picked.every((row) => row.job_id === jobId)
  return {
    picked,
    singleJob,
    jobId: singleJob ? jobId : undefined,
    targets: singleJob
      ? ['under_review', 'shortlisted', 'rejected'].filter((status) =>
          picked.every((row) => row.transitions.includes(status)),
        )
      : [],
  }
}
