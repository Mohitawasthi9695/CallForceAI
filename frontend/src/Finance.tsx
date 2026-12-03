import { useEffect, useState } from 'react'
import { api } from './api'

type Totals = { calls: number; revenue_cents: number; cost_cents: number; profit_cents: number }
type Row = Totals & { organization_id: number; organization: string }
type Report = { totals: Totals; rows: Row[] }
type Org = { id: number; name: string }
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
    loss_only: false,
  })
  const [orgs, setOrgs] = useState<Org[]>([])
  const [report, setReport] = useState<Report | null>(null)
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [error, setError] = useState('')
  const [downloading, setDownloading] = useState(false)

  const params = new URLSearchParams({ from: filters.from, to: filters.to })
  if (filters.organization_id) params.set('organization_id', filters.organization_id)
  if (filters.loss_only) params.set('loss_only', '1')
  const query = params.toString()

  useEffect(() => {
    api<{ data: Org[] }>('/organizations?per_page=100')
      .then((r) => setOrgs(r.data))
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
  }

  const matchingRows = report?.rows.filter((row) => row.organization.toLowerCase().includes(search.trim().toLowerCase())) ?? []
  const pageCount = Math.max(1, Math.ceil(matchingRows.length / PAGE_SIZE))
  const visibleRows = matchingRows.slice((page - 1) * PAGE_SIZE, page * PAGE_SIZE)
  const firstVisibleRow = matchingRows.length === 0 ? 0 : (page - 1) * PAGE_SIZE + 1
  const lastVisibleRow = Math.min(page * PAGE_SIZE, matchingRows.length)

  // A plain link can't send the Bearer token, so fetch the file first
  async function download() {
    setDownloading(true)
    setError('')
    try {
      const res = await fetch(`/api/finance/report/export?${query}`, {
        headers: {
          Accept: 'application/json',
          Authorization: `Bearer ${localStorage.getItem('token')}`,
        },
      })
      if (!res.ok) throw new Error('Export failed')

      const url = URL.createObjectURL(await res.blob())
      const link = document.createElement('a')
      link.href = url
      link.download = `finance_${filters.from}_${filters.to}.csv`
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
          <span>Search organization</span>
          <input className="filter-control" type="search" placeholder="Enter a name" value={search}
            onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
        </label>
        <label className="finance-checkbox">
          <input type="checkbox" checked={filters.loss_only}
            onChange={(e) => change({ loss_only: e.target.checked })} />
          <span>Loss-making only</span>
        </label>
        <button className="button-primary finance-export" onClick={download} disabled={downloading || !report}>
          {downloading ? 'Exporting…' : 'Export CSV'}
        </button>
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
                <tr><th>Organization</th><th>Calls</th><th>Revenue</th><th>Cost</th><th>Profit</th></tr>
              </thead>
              <tbody>
                {visibleRows.map((row) => (
                  <tr key={row.organization_id}>
                    <td>{row.organization}</td>
                    <td>{row.calls}</td>
                    <td>{format(row.revenue_cents)}</td>
                    <td>{format(row.cost_cents)}</td>
                    <td className={row.profit_cents < 0 ? 'loss' : ''}>{format(row.profit_cents)}</td>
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
        </>
      )}
    </>
  )
}
