import axios from 'axios'
import { apiBaseUrl } from './config'

export const api = axios.create({ timeout: 30000, headers: { Accept: 'application/json' } })

api.interceptors.request.use((cfg) => {
  cfg.baseURL = apiBaseUrl()
  const token = localStorage.getItem('ecclesia.token')
  if (token) cfg.headers.Authorization = `Bearer ${token}`
  return cfg
})

let onUnauthorized = () => {}
export function setUnauthorizedHandler(fn) { onUnauthorized = fn }

api.interceptors.response.use(
  (r) => r,
  (err) => {
    if (err.response?.status === 401) onUnauthorized()
    return Promise.reject(err)
  },
)

export function errorMessage(err) {
  const d = err?.response?.data
  if (d?.errors) return Object.values(d.errors).flat().join(' ')
  if (d?.message) return d.message
  if (!err?.response) return 'Cannot reach the server. You appear to be offline.'
  return err.message || 'Something went wrong.'
}
