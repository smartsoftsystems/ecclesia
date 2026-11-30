// Where is the API? Order of precedence:
//  1. a server URL the user saved on this device (mobile/desktop installs)
//  2. VITE_API_URL baked in at build time
//  3. same origin "/api" (SPA served by Laravel, or Vite dev proxy)
const KEY = 'ecclesia.apiUrl'

export function apiBaseUrl() {
  try {
    const saved = localStorage.getItem(KEY)
    if (saved) return saved.replace(/\/+$/, '')
  } catch { /* storage unavailable */ }
  return import.meta.env.VITE_API_URL || '/api'
}

export function setApiBaseUrl(url) {
  try {
    if (url) localStorage.setItem(KEY, url.replace(/\/+$/, ''))
    else localStorage.removeItem(KEY)
  } catch { /* ignore */ }
}

export function deviceId() {
  try {
    let id = localStorage.getItem('ecclesia.deviceId')
    if (!id) {
      id = crypto.randomUUID()
      localStorage.setItem('ecclesia.deviceId', id)
    }
    return id
  } catch {
    return 'unknown-device'
  }
}
