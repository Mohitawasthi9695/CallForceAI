import { useEffect, useState } from 'react'
import { api } from './api'
import { useAuth } from './auth'
import FormModal from './FormModal'
import ToggleSwitch from './ToggleSwitch'

type Package = { id: number; name: string; price_cents: number; credits: number; is_active: boolean }
type Org = { id: number; name: string; wallet_credits: number; is_active: boolean }
type Form = { id?: number; name: string; price: string; credits: string; is_active: boolean }
type Purchase = {
  id: number
  organization?: { name: string }
  package?: { name: string }
  credits: number
  price_cents: number
  status: string
  created_at: string
  paid_at: string | null
}
type PurchasePage = { data: Purchase[]; current_page: number; last_page: number; total: number }
type GatewaySettings = {
  stripe_secret_configured: boolean
  webhook_secret_configured: boolean
  stripe_secret_source: string
  webhook_secret_source: string
  currency: string
}
type GatewayForm = { stripe_secret: string; webhook_secret: string; clear_stripe_secret: boolean; clear_webhook_secret: boolean }

export default function Packages() {
  const { user } = useAuth()
  const canPay = !!user?.permissions.includes('payments.manage')
  const canManageGateway = !!user?.permissions.includes('payment-settings.manage')

  const [packages, setPackages] = useState<Package[]>([])
  const [orgs, setOrgs] = useState<Org[]>([])
  const [orgId, setOrgId] = useState('')
  const [purchases, setPurchases] = useState<PurchasePage | null>(null)
  const [purchasePage, setPurchasePage] = useState(1)
  const [purchaseStatus, setPurchaseStatus] = useState('')
  const [form, setForm] = useState<Form | null>(null)
  const [error, setError] = useState('')
  const [busy, setBusy] = useState(false)
  const [version, setVersion] = useState(0)
  const [gatewaySettings, setGatewaySettings] = useState<GatewaySettings | null>(null)
  const [gatewayForm, setGatewayForm] = useState<GatewayForm | null>(null)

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

  useEffect(() => {
    if (!canPay) return
    const params = new URLSearchParams({ page: String(purchasePage) })
    if (purchaseStatus) params.set('status', purchaseStatus)
    api<PurchasePage>(`/package-purchases?${params}`)
      .then(setPurchases)
      .catch((e: Error) => setError(e.message))
  }, [canPay, purchasePage, purchaseStatus, version])

  useEffect(() => {
    if (!canManageGateway) return
    api<GatewaySettings>('/payment-gateway-settings').then(setGatewaySettings)
      .catch((e: Error) => setError(e.message))
  }, [canManageGateway, version])

  async function run(request: () => Promise<unknown>) {
    setBusy(true)
    setError('')
    try {
      await request()
      setForm(null)
      setGatewayForm(null)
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
        {canManageGateway && <button className="button-secondary" onClick={() => {
          setError('')
          setGatewayForm({ stripe_secret: '', webhook_secret: '', clear_stripe_secret: false, clear_webhook_secret: false })
        }}>Payment settings</button>}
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
              <ToggleSwitch card wide label="Available for purchase" description="Inactive packages stay in the catalog but cannot be purchased."
                checked={form.is_active} onChange={(checked) => setForm({ ...form, is_active: checked })} />
            </div>
          </section>
        </FormModal>
      )}

      {gatewayForm && (
        <FormModal title="Stripe test mode settings"
          description="Secrets are encrypted before storage and are never returned to the browser. Leave a field blank to keep its current value."
          onClose={() => setGatewayForm(null)}
          onSubmit={(event) => {
            event.preventDefault()
            run(() => api<GatewaySettings>('/payment-gateway-settings', {
              method: 'PATCH', body: JSON.stringify(gatewayForm),
            }).then(setGatewaySettings))
          }}
          submitLabel="Save settings" busy={busy} error={error}>
          <section className="form-section" aria-label="Stripe credentials">
            <div className="form-section-heading">
              <h3>Credentials</h3>
              <p>Stored values stay hidden. Environment credentials remain active as a fallback.</p>
            </div>
            <div className="form-grid">
              <label className="form-field form-field-wide">
                <span>Stripe secret key</span>
                <input type="password" autoComplete="new-password" placeholder={gatewaySettings?.stripe_secret_configured ? 'Configured and hidden' : 'sk_test_…'}
                  value={gatewayForm.stripe_secret} onChange={(e) => setGatewayForm({ ...gatewayForm, stripe_secret: e.target.value, clear_stripe_secret: false })} />
                <small>Source: {gatewaySettings?.stripe_secret_source ?? 'checking'} · Currency: {gatewaySettings?.currency?.toUpperCase()}</small>
              </label>
              {gatewaySettings?.stripe_secret_configured && <ToggleSwitch card wide label="Clear stored Stripe key" description="The environment key, if present, remains active."
                checked={gatewayForm.clear_stripe_secret} onChange={(checked) => setGatewayForm({ ...gatewayForm, clear_stripe_secret: checked, stripe_secret: '' })} />}
              <label className="form-field form-field-wide">
                <span>Webhook signing secret</span>
                <input type="password" autoComplete="new-password" placeholder={gatewaySettings?.webhook_secret_configured ? 'Configured and hidden' : 'whsec_…'}
                  value={gatewayForm.webhook_secret} onChange={(e) => setGatewayForm({ ...gatewayForm, webhook_secret: e.target.value, clear_webhook_secret: false })} />
                <small>Use the signing secret printed by `stripe listen` in test mode.</small>
              </label>
              {gatewaySettings?.webhook_secret_configured && <ToggleSwitch card wide label="Clear stored webhook secret" description="The environment secret, if present, remains active."
                checked={gatewayForm.clear_webhook_secret} onChange={(checked) => setGatewayForm({ ...gatewayForm, clear_webhook_secret: checked, webhook_secret: '' })} />}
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
                  <ToggleSwitch compact label={`Active: ${p.name}`} checked={p.is_active} disabled={busy}
                    onChange={(checked) => run(() => api(`/packages/${p.id}`, {
                      method: 'PATCH',
                      body: JSON.stringify({ is_active: checked }),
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

      {canPay && <section className="purchase-history">
        <div className="section-heading-row">
          <div><h3>Purchase history</h3><p>Recent package checkouts and wallet credit purchases.</p></div>
          <select aria-label="Filter purchases by status" value={purchaseStatus}
            onChange={(e) => { setPurchaseStatus(e.target.value); setPurchasePage(1) }}>
            <option value="">All statuses</option><option value="pending">Pending</option><option value="paid">Paid</option><option value="failed">Failed</option>
          </select>
        </div>
        <div className="table-wrap">
          <table>
            <thead><tr><th>Organization</th><th>Package</th><th>Credits</th><th>Amount</th><th>Status</th><th>Purchased</th></tr></thead>
            <tbody>{purchases?.data.map((purchase) => (
              <tr key={purchase.id}>
                <td>{purchase.organization?.name ?? 'Organization unavailable'}</td>
                <td>{purchase.package?.name ?? 'Package unavailable'}</td>
                <td>{purchase.credits.toLocaleString()}</td>
                <td>${(purchase.price_cents / 100).toFixed(2)}</td>
                <td>{purchase.status}</td>
                <td>{new Date(purchase.paid_at ?? purchase.created_at).toLocaleString()}</td>
              </tr>
            ))}</tbody>
          </table>
        </div>
        {purchases && purchases.data.length === 0 && <p className="empty-state">No purchases found for this status.</p>}
        {purchases && <div className="pagination-bar">
          <span className="pagination-summary">{purchases.total} total purchases</span>
          <div className="pagination-controls" aria-label="Purchase history pages">
            <button className="pagination-button" disabled={purchasePage <= 1} onClick={() => setPurchasePage((current) => current - 1)}>Previous</button>
            <span className="pagination-page">Page {purchases.current_page} of {purchases.last_page}</span>
            <button className="pagination-button" disabled={purchasePage >= purchases.last_page} onClick={() => setPurchasePage((current) => current + 1)}>Next</button>
          </div>
        </div>}
      </section>}
    </>
  )
}
