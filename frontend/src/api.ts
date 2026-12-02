export async function api<T>(path: string, options: RequestInit = {}): Promise<T> {
  const token = localStorage.getItem('token')
  const headers = new Headers(options.headers)
  headers.set('Accept', 'application/json')
  if (token) headers.set('Authorization', `Bearer ${token}`)
  if (typeof options.body === 'string') headers.set('Content-Type', 'application/json')

  const res = await fetch(`/api${path}`, { ...options, headers })

  if (res.status === 401 && token) {
    localStorage.removeItem('token')
    window.location.assign('/login')
  }

  if (!res.ok) {
    const body = await res.json().catch(() => null)
    throw new Error(body?.message ?? 'Request failed')
  }

  return (res.status === 204 ? undefined : await res.json()) as T
}