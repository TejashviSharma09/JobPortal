function DashboardPlaceholder({ title }: { title: string }) {
  return (
    <div className="space-y-3">
      <h1 className="text-2xl font-bold">{title}</h1>
      <p className="text-sm text-muted-foreground">
        Route foundation only. Live dashboard data and actions will be connected in later tasks.
      </p>
    </div>
  )
}

export function CandidateDashboard() {
  return <DashboardPlaceholder title="Candidate dashboard" />
}
export function RecruiterDashboard() {
  return <DashboardPlaceholder title="Recruiter dashboard" />
}
export function AdminDashboard() {
  return <DashboardPlaceholder title="Admin dashboard" />
}
