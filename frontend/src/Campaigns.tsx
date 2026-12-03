import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from './api'
import FormModal from './FormModal'

type Campaign = {
  id: number
  name: string
  status: string
  outbound_number: string | null
  organization?: { id: number; name: string }
  agent?: { id: number; name: string }
  contacts_count: number
  pending_count: number
  dialing_count: number
  in_progress_count: number
  ended_count: number
  declined_count: number
  unanswered_count: number
  failed_count: number
  cancelled_count: number
}

type Agent = { id: number; name: string; phone_number: string | null; organization?: { name: string } }
type Organization = { id: number; name: string }
type Paginated<T> = { data: T[]; current_page: number; last_page: number; total: number }

export default function Campaigns() {
  const [filters, setFilters] = useState({ search: '', status: '', organization_id: '', agent_id: '', from: '', to: '' })
  const [result, setResult] = useState<Paginated<Campaign> | null>(null)
  const [agents, setAgents] = useState<Agent[]>([])
  const [organizations, setOrganizations] = useState<Organization[]>([])
  const [page, setPage] = useState(1)
  const [version, setVersion] = useState(0)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [showCreate, setShowCreate] = useState(false)
  const [outboundNumber, setOutboundNumber] = useState('')

  useEffect(() => {
    api<Paginated<Agent>>('/agents?direction=outbound&status=active&per_page=100')
      .then((response) => setAgents(response.data))
      .catch((requestError: Error) => setError(requestError.message))
    api<Paginated<Organization>>('/organizations?per_page=100')
      .then((response) => setOrganizations(response.data))
      .catch((requestError: Error) => setError(requestError.message))
  }, [])

  useEffect(() => {
    let ignore = false
    const params = new URLSearchParams({ page: String(page) })
    Object.entries(filters).forEach(([key, value]) => { if (value) params.set(key, value) })

    api<Paginated<Campaign>>(`/campaigns?${params}`)
      .then((response) => { if (!ignore) setResult(response) })
      .catch((requestError: Error) => { if (!ignore) setError(requestError.message) })

    return () => { ignore = true }
  }, [filters, page, version])

  const running = result?.data.some((campaign) => campaign.status === 'running') ?? false

  useEffect(() => {
    if (!running) return
    const timer = setInterval(() => setVersion((current) => current + 1), 3000)
    return () => clearInterval(timer)
  }, [running])

  function updateFilter(key: keyof typeof filters, value: string) {
    setFilters((current) => ({ ...current, [key]: value }))
    setPage(1)
  }

  async function run(request: () => Promise<unknown>) {
    setBusy(true)
    setError('')
    try {
      await request()
      setVersion((current) => current + 1)
      return true
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Request failed')
      return false
    } finally {
      setBusy(false)
    }
  }

  async function create(event: { preventDefault(): void; currentTarget: HTMLFormElement }) {
    event.preventDefault()
    const formData = new FormData(event.currentTarget)

    if (await run(() => api('/campaigns', { method: 'POST', body: formData }))) {
      setShowCreate(false)
      setPage(1)
    }
  }

  return (
    <>
      <h2>Campaigns</h2>

      <section className="finance-filters campaign-filters" aria-label="Filter campaigns">
        <label className="filter-field">
          <span>Search campaigns</span>
          <input className="filter-control" type="search" placeholder="Enter a campaign name" value={filters.search}
            onChange={(event) => updateFilter('search', event.target.value)} />
        </label>
        <label className="filter-field">
          <span>Status</span>
          <select className="filter-control" aria-label="Filter campaign status" value={filters.status} onChange={(event) => updateFilter('status', event.target.value)}>
            <option value="">All statuses</option>
            {['draft', 'running', 'paused', 'stopped', 'completed'].map((status) => <option key={status} value={status}>{status}</option>)}
          </select>
        </label>
        <label className="filter-field">
          <span>Agent</span>
          <select className="filter-control" aria-label="Filter by agent" value={filters.agent_id} onChange={(event) => updateFilter('agent_id', event.target.value)}>
            <option value="">All agents</option>
            {agents.map((agent) => <option key={agent.id} value={agent.id}>{agent.name}</option>)}
          </select>
        </label>
        <label className="filter-field">
          <span>Organization</span>
          <select className="filter-control" aria-label="Filter by organization" value={filters.organization_id} onChange={(event) => updateFilter('organization_id', event.target.value)}>
            <option value="">All organizations</option>
            {organizations.map((organization) => <option key={organization.id} value={organization.id}>{organization.name}</option>)}
          </select>
        </label>
        <label className="filter-field">
          <span>From date</span>
          <input className="filter-control" type="date" value={filters.from} onChange={(event) => updateFilter('from', event.target.value)} />
        </label>
        <label className="filter-field">
          <span>To date</span>
          <input className="filter-control" type="date" value={filters.to} onChange={(event) => updateFilter('to', event.target.value)} />
        </label>
        <div className="campaign-filter-actions">
          <button className="button-primary" onClick={() => { setError(''); setOutboundNumber(''); setShowCreate(true) }}>Create campaign</button>
        </div>
      </section>

      {error && !showCreate && <p className="form-error" role="alert">{error}</p>}
      {showCreate && (
        <FormModal title="Create campaign"
          description="Choose an outbound agent and caller ID, then upload a CSV or Excel contact list."
          onClose={() => setShowCreate(false)} onSubmit={create} submitLabel="Create campaign" busy={busy} error={error}>
          <section className="form-section" aria-labelledby="campaign-setup-heading">
            <div className="form-section-heading">
              <h3 id="campaign-setup-heading">Campaign setup</h3>
              <p>Campaigns start as drafts. Each campaign is capped at 5,000 unique contacts.</p>
            </div>
            <div className="form-grid">
              <label className="form-field form-field-wide">
                <span>Campaign name <span className="required-mark">*</span></span>
                <input autoFocus name="name" placeholder="e.g. December follow-up" required maxLength={255} />
              </label>
              <label className="form-field form-field-wide">
                <span>Outbound agent <span className="required-mark">*</span></span>
                <select name="agent_id" required defaultValue="" onChange={(event) => {
                  const selectedAgent = agents.find((agent) => String(agent.id) === event.target.value)
                  setOutboundNumber(selectedAgent?.phone_number ?? '')
                }}>
                  <option value="" disabled>Select an active outbound agent</option>
                  {agents.map((agent) => <option key={agent.id} value={agent.id}>{agent.name} · {agent.organization?.name}</option>)}
                </select>
                {agents.length === 0 && <small>No active outbound agents are available. Create or activate an outbound agent first.</small>}
              </label>
              <label className="form-field form-field-wide">
                <span>Outbound number <span className="required-mark">*</span></span>
                <input name="outbound_number" type="tel" autoComplete="tel" placeholder="+14155552671" value={outboundNumber} required
                  pattern="\+[1-9][0-9]{7,14}" onChange={(event) => setOutboundNumber(event.target.value)} />
                <small>Use E.164 format. This number will be used as the caller ID.</small>
              </label>
              <div className="form-field form-field-wide">
                <div className="campaign-file-heading">
                  <label className="campaign-file-label" htmlFor="campaign-contact-file">
                    Contact list (CSV or XLSX) <span className="required-mark">*</span>
                  </label>
                  <a className="button-link campaign-template-link" href="/samples/campaign-contacts-sample.xlsx" download aria-label="Download sample Excel file">
                    <svg viewBox="0 0 20 20" aria-hidden="true" focusable="false">
                      <path d="M10 2.5v9m0 0 3.5-3.5M10 11.5 6.5 8M3.5 13v3.25c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25V13" />
                    </svg>
                    <span>Sample File</span>
                  </a>
                </div>
                <input id="campaign-contact-file" name="file" type="file" accept=".csv,.xlsx,text/csv" required />
              </div>
            </div>
          </section>
        </FormModal>
      )}

      {!result ? <p>Loading…</p> : <>
        <div className="table-wrap">
          <table>
            <thead><tr>
              <th>Campaign</th><th>Organization</th><th>Agent / caller ID</th><th>Status</th>
              <th>Total</th><th>Pending</th><th>Calling</th><th>Ended</th><th>Declined</th><th>Unanswered</th><th>Failed</th><th>Cancelled</th><th>Actions</th>
            </tr></thead>
            <tbody>{result.data.map((campaign) => (
              <tr key={campaign.id}>
                <td><Link to={`/campaigns/${campaign.id}`}>{campaign.name}</Link></td>
                <td>{campaign.organization?.name}</td>
                <td>{campaign.agent?.name}<small className="table-subtext">{campaign.outbound_number ?? '—'}</small></td>
                <td><span className={`campaign-status status-${campaign.status}`}>{campaign.status}</span></td>
                <td>{campaign.contacts_count}</td><td>{campaign.pending_count}</td>
                <td>{campaign.dialing_count + campaign.in_progress_count}</td><td>{campaign.ended_count}</td>
                <td>{campaign.declined_count}</td><td>{campaign.unanswered_count}</td><td>{campaign.failed_count}</td><td>{campaign.cancelled_count}</td>
                <td className="row-actions">
                  {(campaign.status === 'draft' || campaign.status === 'paused') && <button className="button-primary" disabled={busy}
                    onClick={() => run(() => api(`/campaigns/${campaign.id}/start`, { method: 'POST' }))}>
                    {campaign.status === 'paused' ? 'Resume' : 'Start'}
                  </button>}
                  {campaign.status === 'running' && <button className="button-secondary" disabled={busy}
                    onClick={() => run(() => api(`/campaigns/${campaign.id}/pause`, { method: 'POST' }))}>Pause</button>}
                  {['draft', 'running', 'paused'].includes(campaign.status) && <button className="button-danger" disabled={busy}
                    onClick={() => window.confirm(`Stop campaign “${campaign.name}”? Pending contacts will be cancelled.`)
                      && run(() => api(`/campaigns/${campaign.id}/stop`, { method: 'POST' }))}>Stop</button>}
                </td>
              </tr>
            ))}</tbody>
          </table>
        </div>
        {result.total === 0 && <p className="empty-state">No campaigns match these filters.</p>}
        <div className="pagination-bar">
          <span className="pagination-summary">{result.total} campaigns</span>
          <div className="pagination-controls">
            <button className="pagination-button" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>Previous</button>
            <span className="pagination-page">Page {result.current_page} of {result.last_page}</span>
            <button className="pagination-button" disabled={page >= result.last_page} onClick={() => setPage((current) => current + 1)}>Next</button>
          </div>
        </div>
      </>}
    </>
  )
}
