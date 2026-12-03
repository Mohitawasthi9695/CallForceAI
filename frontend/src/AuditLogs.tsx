import { useEffect, useState } from 'react'
import { api } from './api'

type AuditLog = {
  id: number
  actor?: { id: number; name: string } | null
  event: string
  subject_type: string | null
  subject_id: number | null
  subject_label: string | null
  old_values: Record<string, unknown> | null
  new_values: Record<string, unknown> | null
  properties: Record<string, unknown> | null
  created_at: string
}

type Paginated = { data: AuditLog[]; current_page: number; last_page: number; total: number }

export default function AuditLogs() {
  const [event, setEvent] = useState('')
  const [page, setPage] = useState(1)
  const [result, setResult] = useState<Paginated | null>(null)
  const [error, setError] = useState('')

  useEffect(() => {
    const params = new URLSearchParams({ page: String(page) })
    if (event) params.set('event', event)

    api<Paginated>(`/audit-logs?${params}`)
      .then((data) => { setResult(data); setError('') })
      .catch((err: Error) => { setError(err.message); setResult(null) })
  }, [event, page])

  return (
    <>
      <h2>Audit log</h2>

      <div className="toolbar">
        <input
          className="toolbar-search"
          type="search"
          aria-label="Filter by event"
          placeholder="Filter by event"
          value={event}
          onChange={(e) => { setEvent(e.target.value); setPage(1) }}
        />
      </div>

      {error && <p role="alert">{error}</p>}
      {!result && !error && <p>Loading…</p>}
      {result && (
        <>
          <div className="table-wrap">
            <table>
              <thead>
                <tr><th>Time</th><th>Actor</th><th>Event</th><th>Subject</th><th>Changes</th></tr>
              </thead>
              <tbody>
                {result.data.map((log) => (
                  <tr key={log.id}>
                    <td>{new Date(log.created_at).toLocaleString()}</td>
                    <td>{log.actor?.name ?? 'System'}</td>
                    <td>{log.event}</td>
                    <td>{log.subject_label ?? (log.subject_type && log.subject_id ? `${log.subject_type} #${log.subject_id}` : '—')}</td>
                    <td>
                      {(log.old_values || log.new_values || log.properties) ? (
                        <details>
                          <summary>View details</summary>
                          <pre>{JSON.stringify({
                            before: log.old_values,
                            after: log.new_values,
                            details: log.properties,
                          }, null, 2)}</pre>
                        </details>
                      ) : '—'}
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>

          {result.data.length === 0 && <p>No audit events found.</p>}
          <div className="toolbar">
            <button disabled={page <= 1} onClick={() => setPage(page - 1)}>Previous</button>
            <span>Page {result.current_page} of {result.last_page} ({result.total} events)</span>
            <button disabled={page >= result.last_page} onClick={() => setPage(page + 1)}>Next</button>
          </div>
        </>
      )}
    </>
  )
}
