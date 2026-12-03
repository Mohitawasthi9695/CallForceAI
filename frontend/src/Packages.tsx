import { useEffect, useState } from 'react'
import { api } from './api'
import { useAuth } from './auth'
import FormModal from './FormModal'

type Package = { id: number; name: string; price_cents: number; credits: number; is_active: boolean }
type Org = { id: number; name: string; wallet_credits: number; is_active: boolean }
type Form = { id?: number; name: string; price: string; credits: string; is_active: boolean }

export default function Packages() {
  const { user } = useAuth()
  const canPay = !!user?.permissions.includes('payments.manage')

  const [packages, setPackages] = useState<Package[]>([])
  const [orgs, setOrgs] = useState<Org[]>([])
  const [orgId, setOrgId] = useState('')
  const [form, setForm] = useState<Form | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [version, setVersion] = useState(0)

  useEffect(() => {
    api<Package[]>('/packages')
      .then(setPackages)
      .catch((e: Error) => setError(e.message))
  }, [version])

  useEffect(() => {
    // Enough for the 60 seeded organizations
    api<{ data: Org[] }>('/organizations?status=active&per_page=100')
      .then((r) => setOrgs(r.data))
      .catch((e: Error) => setError(e.message))
  }, [])

  async function run(request: () => Promise<unknown>) {
    setBusy(true)
    setError('')
    try {
      await request()
      setForm(null)
      setVersion((v) => v + 1)
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Request failed')
    } finally {
      setBusy(false)
    }
  }

  function submit(e: { preventDefault(): void }) {
    e.preventDefault()
    if (!form) return

    const body = JSON.stringify({
      name: form.name,
      price_cents: Math.round(Number(form.price) * 100),
      credits: Number(form.credits),
      is_active: form.is_active,
    })

    run(() => api(form.id ? `/packages/${form.id}` : '/packages', {
      method: form.id ? 'PATCH' : 'POST',
      body,
    }))
  }

  async function buy(pkg: Package) {
    setBusy(true)
    setError('')
    try {
      const { url } = await api<{ url: string }>(`/organizations/${orgId}/purchases`, {
        method: 'POST',
        body: JSON.stringify({ package_id: pkg.id }),
      })
      window.location.assign(url) // Stripe hosted checkout
    } catch (e) {
      setError(e instanceof Error ? e.message : 'Checkout failed')
      setBusy(false)
    }
  }

  const selected = orgs.find((o) => String(o.id) === orgId)

  return (
    <>
      <h2>Packages</h2>

      <div className="toolbar">
        <button className="button-primary" onClick={() => { setError(''); setForm({ name: '', price: '', credits: '', is_active: true }) }}>Add package</button>
        {canPay && (
          <select value={orgId} onChange={(e) => setOrgId(e.target.value)}>
            <option value="">Select organization to buy for</option>
            {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
          </select>
        )}
        {selected && <span>Wallet: {selected.wallet_credits} credits</span>}
      </div>

      {error && !form && <p className="form-error" role="alert">{error}</p>}

      {form && (
        <FormModal
          title={form.id ? 'Edit package' : 'Add package'}
          description="Set the package price and the number of credits an organization receives after a successful payment."
          onClose={() => setForm(null)}
          onSubmit={submit}
          submitLabel={form.id ? 'Save changes' : 'Create package'}
          busy={busy}
          error={error}
        >
          <section className="form-section" aria-labelledby="package-details-heading">
            <div className="form-section-heading">
              <h3 id="package-details-heading">Package details</h3>
              <p>Customers will see the name, price, and credits when choosing a package.</p>
            </div>
            <div className="form-grid">
              <label className="form-field form-field-wide">
                <span>Package name <span className="required-mark">*</span></span>
                <input autoFocus name="name" placeholder="e.g. Growth" value={form.name} required maxLength={255}
                  onChange={(e) => setForm({ ...form, name: e.target.value })} />
              </label>
              <label className="form-field">
                <span>Price (USD) <span className="required-mark">*</span></span>
                <div className="input-with-prefix"><span aria-hidden="true">$</span><input name="price" type="number" min="0.01" step="0.01" inputMode="decimal" placeholder="49.00" value={form.price} required
                  onChange={(e) => setForm({ ...form, price: e.target.value })} /></div>
                <small>Charged once through Stripe checkout.</small>
              </label>
              <label className="form-field">
                <span>Credits included <span className="required-mark">*</span></span>
                <input name="credits" type="number" min="1" step="1" inputMode="numeric" placeholder="1000" value={form.credits} required
                  onChange={(e) => setForm({ ...form, credits: e.target.value })} />
                <small>Added to the organization wallet after payment.</small>
              </label>
              <label className="switch-card form-field-wide">
                <input type="checkbox" checked={form.is_active} onChange={(e) => setForm({ ...form, is_active: e.target.checked })} />
                <span><strong>Available for purchase</strong><small>Inactive packages stay in the catalog but cannot be purchased.</small></span>
              </label>
            </div>
          </section>
        </FormModal>
      )}

      <div className="table-wrap">
        <table>
          <thead>
            <tr><th>Name</th><th>Price</th><th>Credits</th><th>Active</th><th /></tr>
          </thead>
          <tbody>
            {packages.map((p) => (
              <tr key={p.id}>
                <td>{p.name}</td>
                <td>${(p.price_cents / 100).toFixed(2)}</td>
                <td>{p.credits}</td>
                <td>
                  <input type="checkbox" aria-label={`Active: ${p.name}`} checked={p.is_active} disabled={busy}
                    onChange={(e) => run(() => api(`/packages/${p.id}`, {
                      method: 'PATCH',
                      body: JSON.stringify({ is_active: e.target.checked }),
                    }))} />
                </td>
                <td>
                  <button className="button-secondary" onClick={() => { setError(''); setForm({
                    id: p.id, name: p.name,
                    price: String(p.price_cents / 100), credits: String(p.credits),
                    is_active: p.is_active,
                  }) }}>Edit</button>{' '}
                  <button className="button-danger" disabled={busy} onClick={() => {
                    if (window.confirm(`Delete ${p.name}?`)) {
                      run(() => api(`/packages/${p.id}`, { method: 'DELETE' }))
                    }
                  }}>Delete</button>{' '}
                  {canPay && (
                    <button disabled={busy || !orgId || !p.is_active} onClick={() => buy(p)}>Buy</button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </>
  )
}
