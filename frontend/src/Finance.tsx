import { useEffect, useState } from 'react'
import { api } from './api'

type Totals = { calls: number; revenue_cents: number; cost_cents: number; profit_cents: number }
type Row = Totals & { organization_id: number; organization: string; margin_percent: number | null }
type LedgerRow = Totals & { id: number; organization_id: number; organization: string; agent_id: number; agent: string; occurred_at: string }
type Paginated<T> = { data: T[]; current_page: number; last_page: number; total: number }
type Report = { totals: Totals; rows: Row[]; ledger: Paginated<LedgerRow> }
type Org = { id: number; name: string }
type Agent = { id: number; name: string; organization?: { name: string } }
const PAGE_SIZE = 10

const money = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })
const format = (cents: number) => money.format(cents / 100)

// YYYY-MM-DD in local time
const toDate = (d: Date) => d.toLocaleDateString('en-CA')

export default function Finance() {
  const [filters, setFilters] = useState({
    from: toDate(new Date(new Date().getFullYear(), 0, 1)),
    to: toDate(new Date()),
    organization_id: '',
    agent_id: '',
    profitability: '',
  })
  const [orgs, setOrgs] = useState<Org[]>([])
  const [agents, setAgents] = useState<Agent[]>([])
  const [report, setReport] = useState<Report | null>(null)
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [ledgerPage, setLedgerPage] = useState(1)
  const [error, setError] = useState('')
  const [downloading, setDownloading] = useState(false)

  const params = new URLSearchParams({ from: filters.from, to: filters.to })
  if (filters.organization_id) params.set('organization_id', filters.organization_id)
  if (filters.agent_id) params.set('agent_id', filters.agent_id)
  if (filters.profitability === 'loss') params.set('loss_only', '1')
  if (filters.profitability === 'profit') params.set('profit_only', '1')
  params.set('ledger_page', String(ledgerPage))
  const query = params.toString()

  useEffect(() => {
    api<{ data: Org[] }>('/organizations?per_page=100')
      .then((r) => setOrgs(r.data))
      .catch((e: Error) => setError(e.message))
    api<Agent[]>('/finance/agents')
      .then(setAgents)
      .catch((e: Error) => setError(e.message))
  }, [])

  useEffect(() => {
    let ignore = false

    api<Report>(`/finance/report?${query}`)
      .then((data) => { if (!ignore) { setReport(data); setError('') } })
      .catch((e: Error) => { if (!ignore) { setReport(null); setError(e.message) } })

    return () => { ignore = true }
  }, [query])

  function change(values: Partial<typeof filters>) {
    setFilters((f) => ({ ...f, ...values }))
    setPage(1)
    setLedgerPage(1)
  }

  const matchingRows = report?.rows.filter((row) => row.organization.toLowerCase().includes(search.trim().toLowerCase())) ?? []
  const pageCount = Math.max(1, Math.ceil(matchingRows.length / PAGE_SIZE))
  const visibleRows = matchingRows.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE)
  const firstVisibleRow = matchingRows.length === 0 ? 0 : (page - 1) * PAGE_SIZE + 1
  const lastVisibleRow = Math.min(page * PAGE_SIZE, matchingRows.length)

  // A plain link can't send the Bearer token, so fetch the file first
  async function download(endpoint: string, filename: string) {
    setDownloading(true)
    setError('')
    try {
      const res = await fetch(`/api${endpoint}?${query}`, {
        headers: {
          Accept: 'application/json',
          Authorization: `Bearer ${localStorage.getItem('token')}`,
        },
      })
      if (!res.ok) throw new Error('Export failed')

      const url = URL.createObjectURL(await res.blob())
      const link = document.createElement('a')
      link.href = url
      link.download = filename
      link.click()
      URL.revokeObjectURL(url)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Export failed')
    } finally {
      setDownloading(false)
    }
  }

  return (
    <>
      <h2>Finance</h2>

      <section className="finance-filters" aria-label="Filter finance report">
        <label className="filter-field">
          <span>From date</span>
          <input className="filter-control" type="date" value={filters.from} onChange={(e) => change({ from: e.target.value })} />
        </label>
        <label className="filter-field">
          <span>To date</span>
          <input className="filter-control" type="date" value={filters.to} onChange={(e) => change({ to: e.target.value })} />
        </label>
        <label className="filter-field">
          <span>Organization</span>
          <select className="filter-control" value={filters.organization_id} onChange={(e) => change({ organization_id: e.target.value })}>
            <option value="">All organizations</option>
            {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
          </select>
        </label>
        <label className="filter-field">
          <span>Agent</span>
          <select className="filter-control" value={filters.agent_id} onChange={(e) => change({ agent_id: e.target.value })}>
            <option value="">All agents</option>
            {agents.map((agent) => <option key={agent.id} value={agent.id}>{agent.name}{agent.organization ? ` · ${agent.organization.name}` : ''}</option>)}
          </select>
        </label>
        <label className="filter-field">
          <span>Profitability</span>
          <select className="filter-control" value={filters.profitability} onChange={(e) => change({ profitability: e.target.value })}>
            <option value="">All results</option><option value="profit">Profit-making only</option><option value="loss">Loss-making only</option>
          </select>
        </label>
        <label className="filter-field">
          <span>Search organization</span>
          <input className="filter-control" type="search" placeholder="Enter a name" value={search}
            onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
        </label>
        <div className="finance-export-actions">
          <button className="button-secondary" onClick={() => download('/finance/report/export', `finance_${filters.from}_${filters.to}.csv`)} disabled={downloading || !report}>
            {downloading ? 'Exporting…' : 'Export totals'}
          </button>
          <button className="button-primary" onClick={() => download('/finance/ledger/export', `call_ledger_${filters.from}_${filters.to}.csv`)} disabled={downloading || !report}>
            {downloading ? 'Exporting…' : 'Export ledger'}
          </button>
        </div>
      </section>

      {error && <p role="alert">{error}</p>}
      {!report && !error && <p>Loading…</p>}

      {report && (
        <>
          <div className="cards">
            <div className="card"><span>Calls</span><strong>{report.totals.calls}</strong></div>
            <div className="card"><span>Revenue</span><strong>{format(report.totals.revenue_cents)}</strong></div>
            <div className="card"><span>Cost</span><strong>{format(report.totals.cost_cents)}</strong></div>
            <div className="card"><span>Profit</span><strong>{format(report.totals.profit_cents)}</strong></div>
          </div>

          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Organization</th><th>Calls</th><th>Revenue</th><th>Cost</th><th>Profit / loss</th><th>Margin</th></tr>
              </thead>
              <tbody>
                {visibleRows.map((row) => (
                  <tr key={row.organization_id}>
                    <td>{row.organization}</td>
                    <td>{row.calls}</td>
                    <td>{format(row.revenue_cents)}</td>
                    <td>{format(row.cost_cents)}</td>
                    <td className={row.profit_cents < 0 ? 'loss' : ''}>{format(row.profit_cents)}</td>
                    <td>{row.margin_percent === null ? '—' : `${row.margin_percent.toFixed(2)}%`}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {matchingRows.length === 0 && <p className="empty-state">No organizations match these filters.</p>}

          <div className="pagination-bar">
            <span className="pagination-summary">
              Showing {firstVisibleRow}–{lastVisibleRow} of {matchingRows.length} organizations
            </span>
            <div className="pagination-controls" aria-label="Finance report pages">
              <button className="pagination-button" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>
                Previous
              </button>
              <span className="pagination-page">Page {page} of {pageCount}</span>
              <button className="pagination-button" disabled={page >= pageCount} onClick={() => setPage((current) => current + 1)}>
                Next
              </button>
            </div>
          </div>

          <section className="finance-ledger-section">
            <div className="section-heading-row">
              <div><h3>Per-call ledger</h3><p>Call-level cost, revenue, and profit for the selected period.</p></div>
            </div>
            <div className="table-wrap">
              <table>
                <thead><tr><th>Date</th><th>Organization</th><th>Agent</th><th>Cost</th><th>Revenue</th><th>Profit / loss</th></tr></thead>
                <tbody>{report.ledger.data.map((entry) => (
                  <tr key={entry.id}>
                    <td>{new Date(entry.occurred_at).toLocaleString()}</td>
                    <td>{entry.organization}</td><td>{entry.agent}</td>
                    <td>{format(entry.cost_cents)}</td><td>{format(entry.revenue_cents)}</td>
                    <td className={entry.profit_cents < 0 ? 'loss' : ''}>{format(entry.profit_cents)}</td>
                  </tr>
                ))}</tbody>
              </table>
            </div>
            {report.ledger.data.length === 0 && <p className="empty-state">No calls match these filters.</p>}
            <div className="pagination-bar">
              <span className="pagination-summary">Showing {report.ledger.data.length} of {report.ledger.total} calls</span>
              <div className="pagination-controls" aria-label="Call ledger pages">
                <button className="pagination-button" disabled={ledgerPage <= 1} onClick={() => setLedgerPage((current) => current - 1)}>Previous</button>
                <span className="pagination-page">Page {report.ledger.current_page} of {report.ledger.last_page}</span>
                <button className="pagination-button" disabled={ledgerPage >= report.ledger.last_page} onClick={() => setLedgerPage((current) => current + 1)}>Next</button>
              </div>
            </div>
          </section>
        </>
      )}
    </>
  )
}
