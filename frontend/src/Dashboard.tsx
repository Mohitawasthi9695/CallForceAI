import { useEffect, useState } from 'react'
import { Bar, BarChart, CartesianGrid, Legend, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts'
import { api } from './api'

type Stats = {
  organizations: { total: number; active: number; inactive: number }
  agents: { total: number; active: number; inactive: number }
  calls_this_month: number
  finance?: { revenue_cents: number; cost_cents: number; profit_cents: number }
  monthly_chart?: { month: string; revenue_cents: number; cost_cents: number }[]
}

const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })
const format = (cents: number) => money.format(cents / 100)

function Card({ label, value, hint }: { label: string; value: string | number; hint?: string }) {
  return (
    <div className="card">
      <span>{label}</span>
      <strong>{value}</strong>
      {hint && <small>{hint}</small>}
    </div>
  )
}

export default function Dashboard() {
  const [stats, setStats] = useState<Stats | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    api<Stats>('/dashboard')
      .then(setStats)
      .catch((err: Error) => setError(err.message))
  }, [])

  if (error) return <p role="alert">{error}</p>
  if (!stats) return <p>Loading…</p>

  const chart = stats.monthly_chart?.map((m) => ({
    month: m.month,
    Revenue: m.revenue_cents / 100,
    Cost: m.cost_cents / 100,
  }))

  return (
    <>
      <h2>Dashboard</h2>

      <div className="cards">
        <Card label="Organizations" value={stats.organizations.total} hint={`${stats.organizations.active} active · ${stats.organizations.inactive} inactive`} />
        <Card label="Agents" value={stats.agents.total} hint={`${stats.agents.active} active · ${stats.agents.inactive} inactive`} />
        <Card label="Calls this month" value={stats.calls_this_month} />
        {stats.finance && (
          <>
            <Card label="Revenue this month" value={format(stats.finance.revenue_cents)} />
            <Card label="Cost this month" value={format(stats.finance.cost_cents)} />
            <Card label="Profit this month" value={format(stats.finance.profit_cents)} />
          </>
        )}
      </div>

      {chart && (
        <>
          <h3>Revenue vs cost (last 12 months)</h3>
          <ResponsiveContainer width="100%" height={320}>
            <BarChart data={chart}>
              <CartesianGrid strokeDasharray="3 3" />
              <XAxis dataKey="month" />
              <YAxis />
              <Tooltip formatter={(value) => money.format(Number(value))} />
              <Legend />
              <Bar dataKey="Revenue" fill="#2563eb" />
              <Bar dataKey="Cost" fill="#f97316" />
            </BarChart>
          </ResponsiveContainer>
        </>
      )}
    </>
  )
}
