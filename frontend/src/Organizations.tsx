import { useEffect, useState } from 'react'
import { api } from './api'
import { useAuth } from './auth'
import FormModal from './FormModal'

const toggles = [
  { key: 'is_active', label: 'Active' },
  { key: 'sms_enabled', label: 'SMS' },
  { key: 'call_transfer_enabled', label: 'Transfer' },
  { key: 'caller_memory_enabled', label: 'Memory' },
] as const

type Organization = {
  id: number
  name: string
  email: string
  phone: string | null
  agents_count: number
  wallet_credits?: number
  profit_cents?: number
} & Record<(typeof toggles)[number]['key'], boolean>

type Paginated = { data: Organization[]; current_page: number; last_page: number; total: number }

type Form = { id?: number; name: string; email: string; phone: string }

export default function Organizations() {
  const { user } = useAuth()
  const canManage = !!user?.permissions.includes('organizations.manage')
  const canSeeFinance = !!user?.permissions.includes('finance.view')
  const canSeeCredits = !!user?.permissions.includes('payments.manage')

  const [search, setSearch] = useState('')
  const [status, setStatus] = useState('')
  const [lossOnly, setLossOnly] = useState(false)
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Paginated | null>(null)
  const [form, setForm] = useState<Form | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [version, setVersion] = useState(0) // bump to reload the list

  useEffect(() => {
    let ignore = false

    // Wait briefly so typing doesn't send a request per key
    const timer = setTimeout(() => {
      const params = new URLSearchParams({ page: String(page) })
      if (search) params.set('search', search)
      if (status) params.set('status', status)
      if (lossOnly) params.set('loss_only', '1')

      api<Paginated>(`/organizations?${params}`)
        .then((data) => { if (!ignore) setResult(data) })
        .catch((err: Error) => { if (!ignore) setError(err.message) })
    }, 300)

    return () => {
      ignore = true
      clearTimeout(timer)
    }
  }, [search, status, lossOnly, page, version])

  async function save(path: string, method: 'POST' | 'PATCH', body: object) {
    setBusy(true)
    setError('')
    try {
      await api(path, { method, body: JSON.stringify(body) })
      setForm(null)
      setVersion((v) => v + 1)
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Save failed')
    } finally {
      setBusy(false)
    }
  }

  function submit(e: { preventDefault(): void }) {
    e.preventDefault()
    if (!form) return
    const { id, ...data } = form
    save(id ? `/organizations/${id}` : '/organizations', id ? 'PATCH' : 'POST', data)
  }

  return (
    <>
      <h2>Organizations</h2>

      <div className="toolbar">
        <input className="toolbar-search" type="search" placeholder="Search name or email" value={search}
          onChange={(e) => { setSearch(e.target.value); setPage(1) }} />
        <select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1) }}>
          <option value="">All statuses</option>
          <option value="active">Active</option>
          <option value="inactive">Inactive</option>
        </select>
        {canSeeFinance && (
          <label>
            <input type="checkbox" checked={lossOnly}
              onChange={(e) => { setLossOnly(e.target.checked); setPage(1) }} />
            Loss-making only
          </label>
        )}
        {canManage && <button className="button-primary" onClick={() => { setError(''); setForm({ name: '', email: '', phone: '' }) }}>Add organization</button>}
      </div>

      {error && !form && <p className="form-error" role="alert">{error}</p>}

      {form && (
        <FormModal
          title={form.id ? 'Edit organization' : 'Add organization'}
          description="Set the organization’s contact details. You can manage its services and credits from the organization list."
          onClose={() => setForm(null)}
          onSubmit={submit}
          submitLabel={form.id ? 'Save changes' : 'Create organization'}
          busy={busy}
          error={error}
        >
          <section className="form-section" aria-labelledby="organization-details-heading">
            <div className="form-section-heading">
              <h3 id="organization-details-heading">Organization details</h3>
              <p>These details help your team identify and contact the organization.</p>
            </div>
            <div className="form-grid">
              <label className="form-field form-field-wide">
                <span>Organization name <span className="required-mark">*</span></span>
                <input autoFocus name="name" autoComplete="organization" placeholder="e.g. Acme Support" value={form.name} required maxLength={255}
                  onChange={(e) => setForm({ ...form, name: e.target.value })} />
              </label>
              <label className="form-field">
                <span>Contact email <span className="required-mark">*</span></span>
                <input name="email" type="email" autoComplete="email" placeholder="team@example.com" value={form.email} required
                  onChange={(e) => setForm({ ...form, email: e.target.value })} />
              </label>
              <label className="form-field">
                <span>Phone number <span className="field-hint">Optional</span></span>
                <input name="phone" type="tel" autoComplete="tel" placeholder="+1 555 0100" value={form.phone}
                  onChange={(e) => setForm({ ...form, phone: e.target.value })} />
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
                  <th>Name</th>
                  <th>Email</th>
                  <th>Agents</th>
                  {canSeeCredits && <th>Wallet credits</th>}
                  {canSeeFinance && <th>Profit</th>}
                  {toggles.map((t) => <th key={t.key}>{t.label}</th>)}
                  {canManage && <th />}
                </tr>
              </thead>
              <tbody>
                {result.data.map((org) => (
                  <tr key={org.id}>
                    <td>{org.name}</td>
                    <td>{org.email}</td>
                    <td>{org.agents_count}</td>
                    {canSeeCredits && <td>{(org.wallet_credits ?? 0).toLocaleString()}</td>}
                    {canSeeFinance && <td>${((org.profit_cents ?? 0) / 100).toFixed(2)}</td>}
                    {toggles.map((t) => (
                      <td key={t.key}>
                        <input type="checkbox" aria-label={`${t.label} for ${org.name}`}
                          checked={org[t.key]} disabled={!canManage || busy}
                          onChange={(e) => save(`/organizations/${org.id}`, 'PATCH', { [t.key]: e.target.checked })} />
                      </td>
                    ))}
                    {canManage && (
                      <td>
                        <button className="button-secondary" onClick={() => { setError(''); setForm({ id: org.id, name: org.name, email: org.email, phone: org.phone ?? '' }) }}>
                          Edit
                        </button>
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {result.total === 0 && <p>No organizations found.</p>}

          <div className="toolbar">
            <button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
            <span>Page {result.current_page} of {result.last_page} ({result.total} total)</span>
            <button disabled={page >= result.last_page} onClick={() => setPage(page + 1)}>Next</button>
          </div>
        </>
      )}
    </>
  )
}
