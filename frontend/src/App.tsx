import { Link, Navigate, NavLink, Outlet, Route, Routes } from 'react-router-dom'
import { useAuth } from './auth'
import Login from './Login'
import Dashboard from './Dashboard'
import Organizations from './Organizations'
import Agents from './Agents'
import Packages from './Packages'
import Finance from './Finance'
import Campaigns from './Campaigns'
import AuditLogs from './AuditLogs'
import OrganizationDetail from './OrganizationDetail'
import CampaignDetail from './CampaignDetail'


const pages = [
  { path: '/', label: 'Dashboard', permission: 'dashboard.view' },
  { path: '/organizations', label: 'Organizations', permission: 'organizations.view' },
  { path: '/agents', label: 'Agents', permission: 'agents.manage' },
  { path: '/packages', label: 'Packages', permission: 'packages.manage' },
  { path: '/finance', label: 'Finance', permission: 'finance.view' },
  { path: '/campaigns', label: 'Campaigns', permission: 'campaigns.manage' },
  { path: '/audit-logs', label: 'Audit log', permission: 'audit-logs.view' },
]

function Layout() {
  const { user, loading, logout } = useAuth()

  if (loading) return <p>Loading…</p>
  if (!user) return <Navigate to="/login" replace />

  return (
    <div className="layout">
      <nav>
        <strong>{user.name}</strong>
        {pages.filter((p) => user.permissions.includes(p.permission)).map((p) => (
          <NavLink key={p.path} to={p.path} end={p.path === '/'}>{p.label}</NavLink>
        ))}
        <button onClick={logout}>Logout</button>
      </nav>
      <main><Outlet /></main>
    </div>
  )
}

function Page({ title, permission }: { title: string; permission: string }) {
  const { user } = useAuth()
  if (!user?.permissions.includes(permission)) return <p>You don't have access to this page.</p>
  return <h2>{title}</h2> // real screens come in the next steps
}

function PaymentResult({ succeeded }: { succeeded: boolean }) {
  return (
    <main>
      <h1>{succeeded ? 'Payment successful' : 'Payment cancelled'}</h1>
      <p>
        {succeeded
          ? 'Your payment is complete. Credits will appear in the organization wallet after Stripe confirms the payment.'
          : 'Checkout was cancelled. No credits were added to the organization wallet.'}
      </p>
      <Link to="/packages">Return to packages</Link>
    </main>
  )
}

const screens: Record<string, React.ReactNode> = {
  '/': <Dashboard />,
  '/organizations': <Organizations />,
  '/agents': <Agents />,
  '/packages': <Packages />,
  '/finance': <Finance />,
  '/campaigns': <Campaigns />,
  '/audit-logs': <AuditLogs />,
}
export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<Login />} />
      <Route path="/payment/success" element={<PaymentResult succeeded />} />
      <Route path="/payment/cancel" element={<PaymentResult succeeded={false} />} />
      <Route element={<Layout />}>
        <Route path="/organizations/:organizationId" element={<OrganizationDetail />} />
        <Route path="/campaigns/:campaignId" element={<CampaignDetail />} />
        {pages.map((p) => (
          <Route
            key={p.path}
            path={p.path}
            element={screens[p.path] ?? <Page title={p.label} permission={p.permission} />}
          />
        ))}
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  )
}
