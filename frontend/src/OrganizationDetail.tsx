import { useEffect, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { api } from './api'
import { useAuth } from './auth'

type Organization = {
  id: number
  name: string
  email: string
  phone: string | null
  is_active: boolean
  sms_enabled: boolean
  call_transfer_enabled: boolean
  caller_memory_enabled: boolean
  wallet_credits?: number
}
type Agent = { id: number; name: string; phone_number: string | null; direction: string; call_type: string; is_active: boolean }
type Transaction = { id: number; agent?: { name: string }; cost_cents: number; revenue_cents: number; occurred_at: string }
type Purchase = { id: number; package?: { name: string }; price_cents: number; credits: number; status: string; paid_at: string | null }
type Detail = { organization: Organization; agents: Agent[]; transactions?: Transaction[]; purchases?: Purchase[] }

const currency = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD' })
const money = (cents: number) => currency.format(cents / 100)

export default function OrganizationDetail() {
  const { organizationId } = useParams()
  const { user } = useAuth()
  const [detail, setDetail] = useState<Detail | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    if (!organizationId) return
    api<Detail>(`/organizations/${organizationId}`)
      .then(setDetail)
      .catch((requestError: Error) => setError(requestError.message))
  }, [organizationId])

  if (!user?.permissions.includes('organizations.view')) return <p>You don’t have access to this organization.</p>
  if (error) return <><Link to="/organizations">← Organizations</Link><p className="form-error" role="alert">{error}</p></>
  if (!detail) return <p>Loading organization…</p>

  const { organization, agents, transactions = [], purchases = [] } = detail

  return (
    <>
      <Link className="button-link" to="/organizations">← All organizations</Link>
      <div className="detail-heading">
        <div>
          <p className="eyebrow">Organization</p>
          <h2>{organization.name}</h2>
          <p>{organization.email}{organization.phone ? ` · ${organization.phone}` : ''}</p>
        </div>
        <span className={`status-pill ${organization.is_active ? 'status-active' : 'status-inactive'}`}>
          {organization.is_active ? 'Active' : 'Inactive'}
        </span>
      </div>

      <div className="cards detail-cards">
        <div className="card"><span>Agents</span><strong>{agents.length}</strong></div>
        {organization.wallet_credits !== undefined && <div className="card"><span>Wallet credits</span><strong>{organization.wallet_credits.toLocaleString()}</strong></div>}
        <div className="card"><span>SMS</span><strong>{organization.sms_enabled ? 'Enabled' : 'Disabled'}</strong></div>
        <div className="card"><span>Call transfer</span><strong>{organization.call_transfer_enabled ? 'Enabled' : 'Disabled'}</strong></div>
        <div className="card"><span>Caller memory</span><strong>{organization.caller_memory_enabled ? 'Enabled' : 'Disabled'}</strong></div>
      </div>

      <section className="detail-section">
        <h3>Agents</h3>
        <div className="table-wrap">
          <table><thead><tr><th>Name</th><th>Number</th><th>Direction</th><th>Type</th><th>Status</th></tr></thead>
            <tbody>{agents.map((agent) => <tr key={agent.id}>
              <td>{agent.name}</td><td>{agent.phone_number ?? '—'}</td><td>{agent.direction}</td><td>{agent.call_type}</td>
              <td>{agent.is_active ? 'Active' : 'Inactive'}</td>
            </tr>)}</tbody>
          </table>
        </div>
        {agents.length === 0 && <p className="empty-state">No agents belong to this organization.</p>}
      </section>

      {user.permissions.includes('payments.manage') && <section className="detail-section">
        <h3>Package purchase history</h3>
        <div className="table-wrap">
          <table><thead><tr><th>Package</th><th>Credits</th><th>Amount</th><th>Status</th><th>Paid</th></tr></thead>
            <tbody>{purchases.map((purchase) => <tr key={purchase.id}>
              <td>{purchase.package?.name ?? 'Package unavailable'}</td><td>{purchase.credits.toLocaleString()}</td>
              <td>{money(purchase.price_cents)}</td><td>{purchase.status}</td>
              <td>{purchase.paid_at ? new Date(purchase.paid_at).toLocaleString() : '—'}</td>
            </tr>)}</tbody>
          </table>
        </div>
        {purchases.length === 0 && <p className="empty-state">No purchases yet.</p>}
      </section>}

      {user.permissions.includes('finance.view') && <section className="detail-section">
        <h3>Recent call transactions</h3>
        <div className="table-wrap">
          <table><thead><tr><th>Date</th><th>Agent</th><th>Cost</th><th>Revenue</th><th>Profit / loss</th></tr></thead>
            <tbody>{transactions.map((transaction) => {
              const profit = transaction.revenue_cents - transaction.cost_cents
              return <tr key={transaction.id}>
                <td>{new Date(transaction.occurred_at).toLocaleString()}</td><td>{transaction.agent?.name ?? 'Agent unavailable'}</td>
                <td>{money(transaction.cost_cents)}</td><td>{money(transaction.revenue_cents)}</td>
                <td className={profit < 0 ? 'loss' : ''}>{money(profit)}</td>
              </tr>
            })}</tbody>
          </table>
        </div>
        {transactions.length === 0 && <p className="empty-state">No call transactions yet.</p>}
      </section>}
    </>
  )
}
