import { useEffect, useState } from 'react'
import { api } from './api'
import { useAuth } from './auth'

type Package = { id: number; name: string; price_cents: number; credits: number; is_active: boolean }
type Org = { id: number; name: string; wallet_credits: number; is_active: boolean }
type Form = { id?: number; name: string; price: string; credits: string }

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
        <button onClick={() => setForm({ name: '', price: '', credits: '' })}>Add package</button>
        {canPay && (
          <select value={orgId} onChange={(e) => setOrgId(e.target.value)}>
            <option value="">Select organization to buy for</option>
            {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
          </select>
        )}
        {selected && <span>Wallet: {selected.wallet_credits} credits</span>}
      </div>

      {error && <p role="alert">{error}</p>}

      {form && (
        <form className="toolbar" onSubmit={submit}>
          <input placeholder="Name" value={form.name} required
            onChange={(e) => setForm({ ...form, name: e.target.value })} />
          <input placeholder="Price (USD)" type="number" min="1" step="0.01" value={form.price} required
            onChange={(e) => setForm({ ...form, price: e.target.value })} />
          <input placeholder="Credits" type="number" min="1" step="1" value={form.credits} required
            onChange={(e) => setForm({ ...form, credits: e.target.value })} />
          <button disabled={busy}>{form.id ? 'Update' : 'Create'}</button>
          <button type="button" onClick={() => setForm(null)}>Cancel</button>
        </form>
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
                  <button onClick={() => setForm({
                    id: p.id, name: p.name,
                    price: String(p.price_cents / 100), credits: String(p.credits),
                  })}>Edit</button>{' '}
                  <button disabled={busy} onClick={() => {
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