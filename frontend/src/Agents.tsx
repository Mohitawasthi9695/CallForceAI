import { useEffect, useState } from 'react'
import { api } from './api'

const voices = ['alloy', 'nova', 'echo', 'shimmer']
const languages = ['en', 'hi', 'ta', 'bn']

type Agent = {
    id: number
    organization_id: number
    organization?: { id: number; name: string }
    name: string
    phone_number: string | null
    voice: string
    languages: string[]
    direction: string
    call_type: string
    is_active: boolean
    call_transfer_enabled: boolean
    transfer_number: string | null
}

type Paginated<T> = { data: T[]; current_page: number; last_page: number; total: number }
type Org = { id: number; name: string }

const empty = {
    id: 0, organization_id: '', name: '', phone_number: '', voice: 'alloy',
    languages: ['en'], direction: 'inbound', call_type: 'web', is_active: true,
    call_transfer_enabled: false, transfer_number: '',
}

export default function Agents() {
    const [filters, setFilters] = useState({ search: '', direction: '', call_type: '', status: '' })
    const [page, setPage] = useState(1)
    const [result, setResult] = useState<Paginated<Agent> | null>(null)
    const [orgs, setOrgs] = useState<Org[]>([])
    const [form, setForm] = useState<typeof empty | null>(null)
    const [error, setError] = useState('')
    const [busy, setBusy] = useState(false)
    const [version, setVersion] = useState(0)

    useEffect(() => {
        // Enough for the 60 seeded organizations
        api<Paginated<Org>>('/organizations?per_page=100')
            .then((r) => setOrgs(r.data))
            .catch((e: Error) => setError(e.message))
    }, [])

    useEffect(() => {
        let ignore = false
        const timer = setTimeout(() => {
            const params = new URLSearchParams({ page: String(page) })
            Object.entries(filters).forEach(([k, v]) => v && params.set(k, v))

            api<Paginated<Agent>>(`/agents?${params}`)
                .then((r) => { if (!ignore) setResult(r) })
                .catch((e: Error) => { if (!ignore) setError(e.message) })
        }, 300)

        return () => { ignore = true; clearTimeout(timer) }
    }, [filters, page, version])

    function filter(key: keyof typeof filters, value: string) {
        setFilters({ ...filters, [key]: value })
        setPage(1)
    }

    function change(values: Partial<typeof empty>) {
        setForm((f) => (f ? { ...f, ...values } : f))
    }

    function edit(a: Agent) {
        setError('')
        setForm({
            ...a,
            organization_id: String(a.organization_id),
            phone_number: a.phone_number ?? '',
            transfer_number: a.transfer_number ?? '',
        })
    }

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
        const { id, ...data } = form
        run(() => api(id ? `/agents/${id}` : '/agents', {
            method: id ? 'PATCH' : 'POST',
            body: JSON.stringify(data),
        }))
    }

    function remove(a: Agent) {
        if (window.confirm(`Delete ${a.name}?`)) {
            run(() => api(`/agents/${a.id}`, { method: 'DELETE' }))
        }
    }

    return (
        <>
            <h2>Agents</h2>

            <div className="toolbar">
                <input placeholder="Search name" value={filters.search} onChange={(e) => filter('search', e.target.value)} />
                <select value={filters.direction} onChange={(e) => filter('direction', e.target.value)}>
                    <option value="">All directions</option>
                    <option value="inbound">Inbound</option>
                    <option value="outbound">Outbound</option>
                </select>
                <select value={filters.call_type} onChange={(e) => filter('call_type', e.target.value)}>
                    <option value="">All call types</option>
                    <option value="sip">SIP</option>
                    <option value="web">Web</option>
                </select>
                <select value={filters.status} onChange={(e) => filter('status', e.target.value)}>
                    <option value="">All statuses</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
                <button onClick={() => { setError(''); setForm(empty) }}>Add agent</button>
            </div>

            {error && <p role="alert">{error}</p>}

            {form && (
                <form className="toolbar" onSubmit={submit}>
                    {!form.id && (
                        <select value={form.organization_id} required onChange={(e) => change({ organization_id: e.target.value })}>
                            <option value="">Select organization</option>
                            {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                        </select>
                    )}
                    <input placeholder="Name" value={form.name} required onChange={(e) => change({ name: e.target.value })} />
                    <select value={form.voice} onChange={(e) => change({ voice: e.target.value })}>
                        {voices.map((v) => <option key={v}>{v}</option>)}
                    </select>
                    <select value={form.direction} onChange={(e) => change({ direction: e.target.value })}>
                        <option value="inbound">Inbound</option>
                        <option value="outbound">Outbound</option>
                    </select>
                    <select value={form.call_type} onChange={(e) => change({ call_type: e.target.value })}>
                        <option value="web">Web</option>
                        <option value="sip">SIP</option>
                    </select>
                    <input placeholder="Phone (+91...)" value={form.phone_number} required={form.call_type === 'sip'}
                        onChange={(e) => change({ phone_number: e.target.value })} />

                    {languages.map((lang) => (
                        <label key={lang}>
                            <input type="checkbox" checked={form.languages.includes(lang)}
                                onChange={(e) => change({
                                    languages: e.target.checked
                                        ? [...form.languages, lang]
                                        : form.languages.filter((l) => l !== lang),
                                })} />
                            {lang}
                        </label>
                    ))}

                    <label>
                        <input type="checkbox" checked={form.is_active} onChange={(e) => change({ is_active: e.target.checked })} />
                        Active
                    </label>
                    <label>
                        <input type="checkbox" checked={form.call_transfer_enabled}
                            onChange={(e) => change({ call_transfer_enabled: e.target.checked })} />
                        Call transfer
                    </label>
                    {form.call_transfer_enabled && (
                        <input placeholder="Transfer number" value={form.transfer_number} required
                            onChange={(e) => change({ transfer_number: e.target.value })} />
                    )}

                    <button disabled={busy}>{form.id ? 'Update' : 'Create'}</button>
                    <button type="button" onClick={() => setForm(null)}>Cancel</button>
                </form>
            )}

            {!result ? <p>Loading…</p> : (
                <>
                    <div className="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th><th>Name</th><th>Organization</th><th>Direction</th>
                                    <th>Type</th><th>Phone</th><th>Status</th><th />
                                </tr>
                            </thead>
                            <tbody>
                                {result.data.map((a) => (
                                    <tr key={a.id}>
                                        <td>{a.id}</td>
                                        <td>{a.name}</td>
                                        <td>{a.organization?.name}</td>
                                        <td>{a.direction}</td>
                                        <td>{a.call_type}</td>
                                        <td>{a.phone_number ?? '-'}</td>
                                        <td>{a.is_active ? 'Active' : 'Inactive'}</td>
                                        <td>
                                            <button onClick={() => edit(a)}>Edit</button>{' '}
                                            <button disabled={busy} onClick={() => remove(a)}>Delete</button>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>

                    {result.total === 0 && <p>No agents found.</p>}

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