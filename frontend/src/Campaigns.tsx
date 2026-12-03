import { useEffect, useState } from 'react'
import { api } from './api'
import FormModal from './FormModal'

type Campaign = {
  id: number
  name: string
  status: string
  organization?: { name: string }
  agent?: { name: string }
  contacts_count: number
  pending_count: number
  completed_count: number
  failed_count: number
}

type Agent = { id: number; name: string; organization?: { name: string } }
type Paginated<T> = { data: T[]; current_page: number; last_page: number }

export default function Campaigns() {
  const [result, setResult] = useState<Paginated<Campaign> | null>(null)
  const [agents, setAgents] = useState<Agent[]>([])
  const [page, setPage] = useState(1)
  const [version, setVersion] = useState(0)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [showCreate, setShowCreate] = useState(false)

  useEffect(() => {
    api<Paginated<Agent>>('/agents?direction=outbound&status=active&per_page=100')
      .then((r) => setAgents(r.data))
      .catch((e: Error) => setError(e.message))
  }, [])

  useEffect(() => {
    let ignore = false

    api<Paginated<Campaign>>(`/campaigns?page=${page}`)
      .then((r) => { if (!ignore) setResult(r) })
      .catch((e: Error) => { if (!ignore) setError(e.message) })

    return () => { ignore = true }
  }, [page, version])

  // Refresh every 3 seconds only while a campaign is running
  const running = result?.data.some((c) => c.status === 'running') ?? false

  useEffect(() => {
    if (!running) return
    const timer = setInterval(() => setVersion((v) => v + 1), 3000)
    return () => clearInterval(timer)
  }, [running])

  async function run(request: () => Promise<unknown>) {
    setBusy(true)
    setError('')
    try {
      await request()
      setVersion((v) => v + 1)
      return true
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Request failed')
      return false
    } finally {
      setBusy(false)
    }
  }

  async function create(e: { preventDefault(): void; currentTarget: HTMLFormElement }) {
    e.preventDefault()
    const form = e.currentTarget
    const body = new FormData(form) // browser sets the multipart header

    if (await run(() => api('/campaigns', { method: 'POST', body }))) {
      setShowCreate(false)
      setPage(1)
    }
  }

  return (
    <>
      <h2>Campaigns</h2>

      <div className="toolbar">
        <button className="button-primary" onClick={() => { setError(''); setShowCreate(true) }}>Create campaign</button>
      </div>

      {error && !showCreate && <p className="form-error" role="alert">{error}</p>}
      {showCreate && (
        <FormModal
          title="Create campaign"
          description="Choose an outbound agent and upload a CSV contact list to prepare a new calling campaign."
          onClose={() => setShowCreate(false)}
          onSubmit={create}
          submitLabel="Create campaign"
          busy={busy}
          error={error}
        >
          <section className="form-section" aria-labelledby="campaign-setup-heading">
            <div className="form-section-heading">
              <h3 id="campaign-setup-heading">Campaign setup</h3>
              <p>Campaigns are created as drafts. Review the details before starting calls.</p>
            </div>
            <div className="form-grid">
              <label className="form-field form-field-wide">
                <span>Campaign name <span className="required-mark">*</span></span>
                <input autoFocus name="name" placeholder="e.g. December follow-up" required maxLength={255} />
              </label>
              <label className="form-field form-field-wide">
                <span>Outbound agent <span className="required-mark">*</span></span>
                <select name="agent_id" required defaultValue="">
                  <option value="" disabled>Select an active outbound agent</option>
                  {agents.map((a) => (
                    <option key={a.id} value={a.id}>{a.name} · {a.organization?.name}</option>
                  ))}
                </select>
                {agents.length === 0 && <small>No active outbound agents are available yet. Create or activate an outbound agent first.</small>}
              </label>
              <label className="form-field form-field-wide">
                <span>Contact list (CSV) <span className="required-mark">*</span></span>
                <input name="file" type="file" accept=".csv,text/csv" required />
                <small>Include a header row with <code>name</code> and <code>phone</code> columns.</small>
              </label>
            </div>
          </section>
        </FormModal>
      )}

      {!result ? <p>Loading…</p> : (
        <>
          <div className="table-wrap">
            <table>
              <thead>
                <tr>
                  <th>Name</th><th>Organization</th><th>Agent</th><th>Status</th>
                  <th>Total</th><th>Pending</th><th>Completed</th><th>Failed</th><th />
                </tr>
              </thead>
              <tbody>
                {result.data.map((c) => (
                  <tr key={c.id}>
                    <td>{c.name}</td>
                    <td>{c.organization?.name}</td>
                    <td>{c.agent?.name}</td>
                    <td>{c.status}</td>
                    <td>{c.contacts_count}</td>
                    <td>{c.pending_count}</td>
                    <td>{c.completed_count}</td>
                    <td>{c.failed_count}</td>
                    <td>
                      {(c.status === 'draft' || c.status === 'paused') && (
                        <button disabled={busy}
                          onClick={() => run(() => api(`/campaigns/${c.id}/start`, { method: 'POST' }))}>
                          {c.status === 'paused' ? 'Resume' : 'Start'}
                        </button>
                      )}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {result.data.length === 0 && <p>No campaigns yet.</p>}

          <div className="toolbar">
            <button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
            <span>Page {result.current_page} of {result.last_page}</span>
            <button disabled={page >= result.last_page} onClick={() => setPage(page + 1)}>Next</button>
          </div>
        </>
      )}
    </>
  )
}
