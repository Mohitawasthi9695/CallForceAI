import { useEffect, useState } from 'react'
import { api } from './api'
import FormModal from './FormModal'
import ToggleSwitch from './ToggleSwitch'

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
    const [filters, setFilters] = useState({ search: '', organization_id: '', direction: '', call_type: '', status: '' })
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
                <input className="toolbar-search" type="search" placeholder="Search name" value={filters.search} onChange={(e) => filter('search', e.target.value)} />
                <select aria-label="Filter by organization" value={filters.organization_id} onChange={(e) => filter('organization_id', e.target.value)}>
                    <option value="">All organizations</option>
                    {orgs.map((organization) => <option key={organization.id} value={organization.id}>{organization.name}</option>)}
                </select>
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
                <button className="button-primary" onClick={() => { setError(''); setForm(empty) }}>Add agent</button>
            </div>

            {error && !form && <p className="form-error" role="alert">{error}</p>}

            {form && (
                <FormModal
                    title={form.id ? 'Edit agent' : 'Add agent'}
                    description="Configure the agent’s organization, voice, and call handling. Required fields are marked with an asterisk."
                    onClose={() => setForm(null)}
                    onSubmit={submit}
                    submitLabel={form.id ? 'Save changes' : 'Create agent'}
                    busy={busy}
                    error={error}
                >
                    <section className="form-section" aria-labelledby="agent-profile-heading">
                        <div className="form-section-heading">
                            <h3 id="agent-profile-heading">Agent profile</h3>
                            <p>Choose which organization this agent belongs to and how it is reached.</p>
                        </div>
                        <div className="form-grid">
                            <label className="form-field">
                                <span>Organization <span className="required-mark">*</span></span>
                                <select autoFocus={!form.id} value={form.organization_id} required onChange={(e) => change({ organization_id: e.target.value })}>
                                    <option value="">Select organization</option>
                                    {orgs.map((o) => <option key={o.id} value={o.id}>{o.name}</option>)}
                                </select>
                            </label>
                            <label className="form-field">
                                <span>Agent name <span className="required-mark">*</span></span>
                                <input autoFocus={!!form.id} autoComplete="name" placeholder="e.g. Customer Care" value={form.name} required maxLength={255}
                                    onChange={(e) => change({ name: e.target.value })} />
                            </label>
                            <label className="form-field">
                                <span>Call direction</span>
                                <select value={form.direction} onChange={(e) => change({ direction: e.target.value })}>
                                    <option value="inbound">Inbound</option>
                                    <option value="outbound">Outbound</option>
                                </select>
                            </label>
                            <label className="form-field">
                                <span>Connection type</span>
                                <select value={form.call_type} onChange={(e) => change({ call_type: e.target.value })}>
                                    <option value="web">Web</option>
                                    <option value="sip">SIP</option>
                                </select>
                            </label>
                            <label className="form-field form-field-wide">
                                <span>Phone number {form.call_type === 'sip' && <span className="required-mark">*</span>}</span>
                                <input type="tel" autoComplete="tel" placeholder="+1 555 0100" value={form.phone_number} required={form.call_type === 'sip'}
                                    onChange={(e) => change({ phone_number: e.target.value })} />
                                <small>{form.call_type === 'sip' ? 'Enter the phone number assigned to this SIP agent.' : 'Optional for web agents.'}</small>
                            </label>
                        </div>
                    </section>

                    <section className="form-section" aria-labelledby="agent-voice-heading">
                        <div className="form-section-heading">
                            <h3 id="agent-voice-heading">Voice &amp; languages</h3>
                            <p>Select the voice and languages this agent can use.</p>
                        </div>
                        <div className="form-grid">
                            <label className="form-field">
                                <span>Voice</span>
                                <select value={form.voice} onChange={(e) => change({ voice: e.target.value })}>
                                    {voices.map((v) => <option key={v} value={v}>{v[0].toUpperCase() + v.slice(1)}</option>)}
                                </select>
                            </label>
                            <fieldset className="form-field form-field-wide choice-fieldset">
                                <legend>Languages</legend>
                                <div className="choice-list">
                                    {languages.map((lang) => (
                                        <label className="choice-card" key={lang}>
                                            <input type="checkbox" checked={form.languages.includes(lang)}
                                                onChange={(e) => change({
                                                    languages: e.target.checked
                                                        ? [...form.languages, lang]
                                                        : form.languages.filter((l) => l !== lang),
                                                })} />
                                            <span>{lang.toUpperCase()}</span>
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        </div>
                    </section>

                    <section className="form-section" aria-labelledby="agent-routing-heading">
                        <div className="form-section-heading">
                            <h3 id="agent-routing-heading">Call handling</h3>
                            <p>Set whether this agent can accept calls and transfer them to another number.</p>
                        </div>
                        <div className="form-grid">
                            <ToggleSwitch card label="Agent active" description="Allow this agent to handle calls."
                                checked={form.is_active} onChange={(checked) => change({ is_active: checked })} />
                            <ToggleSwitch card label="Call transfer" description="Allow calls to be transferred to a phone number."
                                checked={form.call_transfer_enabled} onChange={(checked) => change({ call_transfer_enabled: checked })} />
                            {form.call_transfer_enabled && (
                                <label className="form-field form-field-wide">
                                    <span>Transfer number <span className="required-mark">*</span></span>
                                    <input autoComplete="tel" type="tel" placeholder="+1 555 0100" value={form.transfer_number} required
                                        onChange={(e) => change({ transfer_number: e.target.value })} />
                                </label>
                            )}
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
                                            <button className="button-secondary" onClick={() => edit(a)}>Edit</button>{' '}
                                            <button className="button-danger" disabled={busy} onClick={() => remove(a)}>Delete</button>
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
