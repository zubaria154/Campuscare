import axios from 'axios'

export const api = axios.create({
  baseURL: '/api/v1',
  headers: { Accept: 'application/json' },
  timeout: 20000,
})

/**
 * Sends the current token with each request and reports a rejected token once.
 * The session store passes these in, so this module does not depend on Pinia.
 */
export function connectSession({ getToken, onExpired }) {
  api.interceptors.request.use((config) => {
    const token = getToken()
    if (token) config.headers.Authorization = `Bearer ${token}`
    return config
  })
  api.interceptors.response.use(undefined, (error) => {
    const sent = error.config?.headers?.Authorization
    // Ignore a late reply to an older token, and a wrong password at sign-in, which sends no token.
    if (error.response?.status === 401 && sent && sent === `Bearer ${getToken()}`) onExpired()
    return Promise.reject(error)
  })
}
