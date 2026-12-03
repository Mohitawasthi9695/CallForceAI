import { useCallback, useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api } from './api'

type Campaign = {
  id: number
  name: string
  status: string
  outbound_number: string | null
  organization?: { name: string }
  agent?: { name: string }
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
type Contact = {
  id: number
  name: string | null
  phone: string
  context: string | null
  custom_fields: Record<string, string> | null
  status: string
  attempts: number
  duration_seconds: number
  failure_reason: string | null
}
type Paginated = { data: Contact[]; current_page: number; last_page: number; total: number }

export default function CampaignDetail() {
  const { campaignId } = useParams()
  const [campaign, setCampaign] = useState<Campaign | null>(null)
  const [contacts, setContacts] = useState<Paginated | null>(null)
  const [status, setStatus] = useState('')
  const [search, setSearch] = useState('')
  const [page, setPage] = useState(1)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)

  const refresh = useCallback(async () => {
    if (!campaignId) return
    const params = new URLSearchParams({ page: String(page) })
    if (status) params.set('status', status)
    if (search) params.set('search', search)
    const [campaignData, contactData] = await Promise.all([
      api<Campaign>(`/campaigns/${campaignId}`),
      api<Paginated>(`/campaigns/${campaignId}/contacts?${params}`),
    ])
    setCampaign(campaignData)
    setContacts(contactData)
    setError('')
  }, [campaignId, page, search, status])

  useEffect(() => {
    let active = true
    async function loadCampaign(): Promise<void> {
      try {
        await refresh()
      } catch (requestError) {
        if (active) setError(requestError instanceof Error ? requestError.message : 'Could not load campaign')
      }
    }
    void loadCampaign()

    return () => {
      active = false
    }
  }, [refresh])

  useEffect(() => {
    if (campaign?.status !== 'running') return
    const timer = setInterval(() => refresh().catch((requestError: Error) => setError(requestError.message)), 3000)
    return () => clearInterval(timer)
  }, [campaign?.status, refresh])

  async function changeStatus(action: 'start' | 'pause' | 'stop') {
    if (!campaignId) return
    if (action === 'stop' && !window.confirm('Stop this campaign and cancel all remaining contacts?')) return
    setBusy(true)
    setError('')
    try {
      await api(`/campaigns/${campaignId}/${action}`, { method: 'POST' })
      await refresh()
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Could not update campaign')
    } finally {
      setBusy(false)
    }
  }

  async function exportReport() {
    if (!campaignId) return
    try {
      const response = await fetch(`/api/campaigns/${campaignId}/report`, {
        headers: { Authorization: `Bearer ${localStorage.getItem('token')}`, Accept: 'text/csv' },
      })
      if (!response.ok) throw new Error('Could not download the campaign report.')
      const url = URL.createObjectURL(await response.blob())
      const link = document.createElement('a')
      link.href = url
      link.download = `campaign_${campaignId}_report.csv`
      link.click()
      URL.revokeObjectURL(url)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Report export failed')
    }
  }

  if (error && !campaign) return <><Link to="/campaigns">← Campaigns</Link><p className="form-error" role="alert">{error}</p></>
  if (!campaign || !contacts) return <p>Loading campaign…</p>

  const terminalCount = campaign.ended_count + campaign.declined_count + campaign.unanswered_count + campaign.failed_count + campaign.cancelled_count
  const callingCount = campaign.dialing_count + campaign.in_progress_count

  return (
    <>
      <Link className="button-link" to="/campaigns">← All campaigns</Link>
      <div className="detail-heading campaign-detail-heading">
        <div>
          <p className="eyebrow">Campaign · {campaign.organization?.name}</p>
          <h2>{campaign.name}</h2>
          <p>{campaign.agent?.name} · Caller ID {campaign.outbound_number ?? '—'}</p>
        </div>
        <div className="row-actions">
          {(campaign.status === 'draft' || campaign.status === 'paused') && <button className="button-primary" disabled={busy}
            onClick={() => changeStatus('start')}>{campaign.status === 'paused' ? 'Resume campaign' : 'Start campaign'}</button>}
          {campaign.status === 'running' && <button className="button-secondary" disabled={busy} onClick={() => changeStatus('pause')}>Pause campaign</button>}
          {['draft', 'running', 'paused'].includes(campaign.status) && <button className="button-danger" disabled={busy} onClick={() => changeStatus('stop')}>Stop campaign</button>}
          <button className="button-secondary" onClick={exportReport}>Export report</button>
        </div>
      </div>
      {error && <p className="form-error" role="alert">{error}</p>}

      <div className="cards detail-cards">
        <div className="card"><span>Status</span><strong className="metric-status">{campaign.status}</strong></div>
        <div className="card"><span>Total contacts</span><strong>{campaign.contacts_count}</strong></div>
        <div className="card"><span>Pending</span><strong>{campaign.pending_count}</strong></div>
        <div className="card"><span>Calling</span><strong>{callingCount}</strong></div>
        <div className="card"><span>Finished</span><strong>{terminalCount}</strong></div>
      </div>

      <section className="detail-section">
        <div className="section-heading-row">
          <div><h3>Contact progress</h3><p>Live state, retry attempts, and call duration for each contact.</p></div>
          <div className="toolbar">
            <input className="toolbar-search" type="search" placeholder="Search name or phone" value={search}
              onChange={(event) => { setSearch(event.target.value); setPage(1) }} />
            <select aria-label="Filter contacts by status" value={status} onChange={(event) => { setStatus(event.target.value); setPage(1) }}>
              <option value="">All statuses</option>
              {['pending', 'dialing', 'in_progress', 'ended', 'declined', 'unanswered', 'failed', 'cancelled'].map((value) => <option key={value}>{value}</option>)}
            </select>
          </div>
        </div>
        <div className="table-wrap">
          <table>
            <thead><tr><th>Name</th><th>Phone</th><th>Status</th><th>Attempts</th><th>Duration</th><th>Context</th><th>Custom fields</th></tr></thead>
            <tbody>{contacts.data.map((contact) => <tr key={contact.id}>
              <td>{contact.name ?? '—'}</td><td>{contact.phone}</td><td>{contact.status}{contact.failure_reason ? ` · ${contact.failure_reason}` : ''}</td>
              <td>{contact.attempts}</td><td>{contact.duration_seconds}s</td><td>{contact.context ?? '—'}</td>
              <td>{contact.custom_fields ? JSON.stringify(contact.custom_fields) : '—'}</td>
            </tr>)}</tbody>
          </table>
        </div>
        {contacts.total === 0 && <p className="empty-state">No contacts match these filters.</p>}
        <div className="pagination-bar">
          <span className="pagination-summary">{contacts.total} contacts</span>
          <div className="pagination-controls">
            <button className="pagination-button" disabled={page <= 1} onClick={() => setPage((current) => current - 1)}>Previous</button>
            <span className="pagination-page">Page {contacts.current_page} of {contacts.last_page}</span>
            <button className="pagination-button" disabled={page >= contacts.last_page} onClick={() => setPage((current) => current + 1)}>Next</button>
          </div>
        </div>
      </section>
    </>
  )
}
