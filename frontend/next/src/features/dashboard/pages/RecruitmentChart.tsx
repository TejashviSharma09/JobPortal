'use client'

import { BarChart, Bar, XAxis, YAxis, Tooltip, ResponsiveContainer } from 'recharts'

export default function RecruitmentChart({ statuses }: { statuses: Record<string, number> }) {
  return (
    <div className="h-64">
      <ResponsiveContainer width="100%" height="100%">
        <BarChart data={Object.entries(statuses).map(([name, count]) => ({ name, count }))}>
          <XAxis dataKey="name" hide />
          <YAxis allowDecimals={false} />
          <Tooltip />
          <Bar dataKey="count" fill="#194a96" />
        </BarChart>
      </ResponsiveContainer>
    </div>
  )
}
