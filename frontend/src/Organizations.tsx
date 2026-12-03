import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { api } from './api'
import { useAuth } from './auth'
import FormModal from './FormModal'
import ToggleSwitch from './ToggleSwitch'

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
type OrganizationFilters = {
  search: string
  status: string
  created_from: string
  created_to: string
  sms_enabled: string
  call_transfer_enabled: string
  caller_memory_enabled: string
  profitability: string
}

export default function Organizations() {
  const { user } = useAuth()
  const canManage = !!user?.permissions.includes('organizations.manage')
  const canSeeFinance = !!user?.permissions.includes('finance.view')
  const canSeeCredits = !!user?.permissions.includes('payments.manage')

  const [filters, setFilters] = useState<OrganizationFilters>({
    search: '', status: '', created_from: '', created_to: '',
    sms_enabled: '', call_transfer_enabled: '', caller_memory_enabled: '', profitability: '',
  })
  const [selectedIds, setSelectedIds] = useState<number[]>([])
  const [bulkOperation, setBulkOperation] = useState('')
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
      Object.entries(filters).forEach(([key, value]) => {
        if (!value || key === 'profitability') return
        params.set(key, value)
      })
      if (filters.profitability === 'profit') params.set('profit_only', '1')
      if (filters.profitability === 'loss') params.set('loss_only', '1')

      api<Paginated>(`/organizations?${params}`)
        .then((data) => { if (!ignore) setResult(data) })
        .catch((err: Error) => { if (!ignore) setError(err.message) })
    }, 300)

    return () => {
      ignore = true
      clearTimeout(timer)
    }
  }, [filters, page, version])

  function updateFilter<K extends keyof OrganizationFilters>(key: K, value: OrganizationFilters[K]) {
    setFilters((current) => ({ ...current, [key]: value }))
    setPage(1)
    setSelectedIds([])
  }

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

  async function bulkManage() {
    if (!bulkOperation || selectedIds.length === 0) return
    if (bulkOperation === 'delete' && !window.confirm(`Delete ${selectedIds.length} selected organizations?`)) return

    setBusy(true)
    setError('')
    try {
      await api('/organizations/bulk', {
        method: 'POST',
        body: JSON.stringify({ organization_ids: selectedIds, operation: bulkOperation }),
      })
      setSelectedIds([])
      setBulkOperation('')
      setVersion((current) => current + 1)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Bulk update failed')
    } finally {
      setBusy(false)
    }
  }

  async function remove(organization: Organization) {
    if (!window.confirm(`Delete ${organization.name}? This will hide it from active organization lists.`)) return
    setBusy(true)
    setError('')
    try {
      await api(`/organizations/${organization.id}`, { method: 'DELETE' })
      setSelectedIds((ids) => ids.filter((id) => id !== organization.id))
      setVersion((current) => current + 1)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Delete failed')
    } finally {
      setBusy(false)
    }
  }

  async function exportCsv() {
    setError('')
    try {
      const params = new URLSearchParams()
      Object.entries(filters).forEach(([key, value]) => {
        if (!value || key === 'profitability') return
        params.set(key, value)
      })
      if (filters.profitability === 'profit') params.set('profit_only', '1')
      if (filters.profitability === 'loss') params.set('loss_only', '1')
      const response = await fetch(`/api/organizations/export?${params}`, {
        headers: { Authorization: `Bearer ${localStorage.getItem('token')}`, Accept: 'text/csv' },
      })
      if (!response.ok) throw new Error('Could not export organizations.')

      const url = URL.createObjectURL(await response.blob())
      const link = document.createElement('a')
      link.href = url
      link.download = 'organizations.csv'
      link.click()
      URL.revokeObjectURL(url)
    } catch (requestError) {
      setError(requestError instanceof Error ? requestError.message : 'Export failed')
    }
  }

  return (
    <>
      <h2>Organizations</h2>

      <section className="finance-filters organization-filters" aria-label="Filter organizations">
        <label className="filter-field">
          <span>Search organization</span>
          <input className="filter-control" type="search" placeholder="Search name or email" value={filters.search}
            onChange={(e) => updateFilter('search', e.target.value)} />
        </label>
        <label className="filter-field">
          <span>Status</span>
          <select className="filter-control" aria-label="Filter by organization status" value={filters.status} onChange={(e) => updateFilter('status', e.target.value)}>
            <option value="">All statuses</option><option value="active">Active</option><option value="inactive">Inactive</option>
          </select>
        </label>
        <label className="filter-field">
          <span>Created from</span>
          <input className="filter-control" type="date" value={filters.created_from} onChange={(e) => updateFilter('created_from', e.target.value)} />
        </label>
        <label className="filter-field">
          <span>Created to</span>
          <input className="filter-control" type="date" value={filters.created_to} onChange={(e) => updateFilter('created_to', e.target.value)} />
        </label>
        <label className="filter-field">
          <span>SMS</span>
          <select className="filter-control" aria-label="Filter by SMS" value={filters.sms_enabled} onChange={(e) => updateFilter('sms_enabled', e.target.value)}>
            <option value="">Any</option><option value="1">Enabled</option><option value="0">Disabled</option>
          </select>
        </label>
        <label className="filter-field">
          <span>Call transfer</span>
          <select className="filter-control" aria-label="Filter by call transfer" value={filters.call_transfer_enabled} onChange={(e) => updateFilter('call_transfer_enabled', e.target.value)}>
            <option value="">Any</option><option value="1">Enabled</option><option value="0">Disabled</option>
          </select>
        </label>
        <label className="filter-field">
          <span>Caller memory</span>
          <select className="filter-control" aria-label="Filter by caller memory" value={filters.caller_memory_enabled} onChange={(e) => updateFilter('caller_memory_enabled', e.target.value)}>
            <option value="">Any</option><option value="1">Enabled</option><option value="0">Disabled</option>
          </select>
        </label>
        {canSeeFinance && <label className="filter-field">
          <span>Profitability</span>
          <select className="filter-control" aria-label="Filter by profitability" value={filters.profitability}
            onChange={(e) => updateFilter('profitability', e.target.value)}>
            <option value="">Any</option><option value="profit">Profit-making</option><option value="loss">Loss-making</option>
          </select>
        </label>}
        <div className="organization-filter-actions">
          <button className="button-secondary" onClick={exportCsv}>Export CSV</button>
          {canManage && <button className="button-primary" onClick={() => { setError(''); setForm({ name: '', email: '', phone: '' }) }}>Add organization</button>}
        </div>
      </section>

      {canManage && selectedIds.length > 0 && <div className="bulk-toolbar">
        <span>{selectedIds.length} selected</span>
        <select aria-label="Bulk organization action" value={bulkOperation} onChange={(e) => setBulkOperation(e.target.value)}>
          <option value="">Choose action</option><option value="activate">Activate</option>
          <option value="deactivate">Deactivate</option><option value="delete">Delete</option>
        </select>
        <button className="button-primary" disabled={busy || !bulkOperation} onClick={bulkManage}>Apply to selected</button>
        <button className="button-secondary" disabled={busy} onClick={() => setSelectedIds([])}>Clear selection</button>
      </div>}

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
                  {canManage && <th><input type="checkbox" aria-label="Select all organizations on this page"
                    checked={result.data.length > 0 && result.data.every((org) => selectedIds.includes(org.id))}
                    onChange={(event) => setSelectedIds((ids) => event.target.checked
                      ? [...new Set([...ids, ...result.data.map((org) => org.id)])]
                      : ids.filter((id) => !result.data.some((org) => org.id === id)))} /></th>}
                  <th>Name</th>
                  <th>Email</th>
                  <th>Agents</th>
                  {canSeeCredits && <th>Wallet credits</th>}
                  {canSeeFinance && <th>Profit</th>}
                  {toggles.map((t) => <th key={t.key}>{t.label}</th>)}
                  <th>Details</th>
                  {canManage && <th>Actions</th>}
                </tr>
              </thead>
              <tbody>
                {result.data.map((org) => (
                  <tr key={org.id}>
                    {canManage && <td><input type="checkbox" aria-label={`Select ${org.name}`}
                      checked={selectedIds.includes(org.id)}
                      onChange={(event) => setSelectedIds((ids) => event.target.checked
                        ? [...ids, org.id]
                        : ids.filter((id) => id !== org.id))} /></td>}
                    <td>{org.name}</td>
                    <td>{org.email}</td>
                    <td>{org.agents_count}</td>
                    {canSeeCredits && <td>{(org.wallet_credits ?? 0).toLocaleString()}</td>}
                    {canSeeFinance && <td>${((org.profit_cents ?? 0) / 100).toFixed(2)}</td>}
                    {toggles.map((t) => (
                      <td key={t.key}>
                        <ToggleSwitch compact label={`${t.label} for ${org.name}`}
                          checked={org[t.key]} disabled={!canManage || busy}
                          onChange={(checked) => save(`/organizations/${org.id}`, 'PATCH', { [t.key]: checked })} />
                      </td>
                    ))}
                    <td><Link className="button-link" to={`/organizations/${org.id}`}>View details</Link></td>
                    {canManage && (
                      <td className="row-actions">
                        <button className="button-secondary" onClick={() => { setError(''); setForm({ id: org.id, name: org.name, email: org.email, phone: org.phone ?? '' }) }}>
                          Edit
                        </button>
                        <button className="button-danger" disabled={busy} onClick={() => remove(org)}>Delete</button>
                      </td>
                    )}
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {result.total === 0 && <p>No organizations found.</p>}

          <div className="toolbar">
            <button disabled={page <= 1} onClick={() => { setSelectedIds([]); setPage(page - 1) }}>Previous</button>
            <span>Page {result.current_page} of {result.last_page} ({result.total} total)</span>
            <button disabled={page >= result.last_page} onClick={() => { setSelectedIds([]); setPage(page + 1) }}>Next</button>
          </div>
        </>
      )}
    </>
  )
}
