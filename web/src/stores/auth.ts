import { isAxiosError } from 'axios'
import { defineStore } from 'pinia'
import { apiClient, clearStoredToken, getStoredToken, storeToken } from '@/lib/api'
import { resetBootstrap, takeBootstrap } from '@/lib/bootstrap'
import { deviceName } from '@/lib/deviceName'
import { useBggImportStore } from './bggImport'
import { useFriendDetailStore } from './friendDetail'
import { useFriendsStore } from './friends'
import { useGamesStore } from './games'
import { useListFiltersStore } from './listFilters'
import { usePlaysStore } from './plays'
import { useShareLinkStore } from './shareLink'
import { storage } from '@/lib/storage'

export interface User {
  id: number
  name: string
  email: string
  bgg_username: string | null
  avatar_url: string | null
  email_verified_at: string | null
  discoverable: boolean
  share_activity: boolean
  interaction_feedback_enabled: boolean
}

interface RegisterPayload {
  name: string
  email: string
  password: string
  password_confirmation: string
}

interface LoginPayload {
  email: string
  password: string
}

interface UpdateProfilePayload {
  name: string
  email: string
  bgg_username?: string | null
  // Solo hace falta (y solo se envía) al cambiar el email.
  current_password?: string
  discoverable: boolean
  share_activity: boolean
  interaction_feedback_enabled: boolean
}

interface UpdatePasswordPayload {
  current_password: string
  password: string
  password_confirmation: string
}

interface ResetPasswordPayload {
  token: string
  email: string
  password: string
  password_confirmation: string
}

interface AuthState {
  user: User | null
  token: string | null
}

/** Un dispositivo con la sesión abierta (cada inicio de sesión es un token aparte). */
export interface DeviceSession {
  id: number
  device_name: string
  last_used_at: string | null
  created_at: string | null
  current: boolean
}

export const useAuthStore = defineStore('auth', {
  state: (): AuthState => ({
    user: null,
    token: getStoredToken(),
  }),

  getters: {
    isAuthenticated: (state) => state.token !== null,
  },

  actions: {
    async register(payload: RegisterPayload) {
      const { data } = await apiClient.post('/register', {
        ...payload,
        device_name: deviceName(),
      })

      this.setSession(data.user, data.token)
    },

    async login(payload: LoginPayload) {
      const { data } = await apiClient.post('/login', {
        ...payload,
        device_name: deviceName(),
      })

      this.setSession(data.user, data.token)
    },

    // La sesión de este dispositivo se cierra al momento, haya o no conexión; el aviso al
    // servidor (que revoca el token) va aparte, con el token que se acaba de borrar. Antes se
    // esperaba la respuesta: sin red o con la API despertando, el botón parecía no hacer nada.
    logout() {
      const token = this.token
      this.clearSession()

      if (token) {
        void apiClient
          .post('/logout', null, { headers: { Authorization: `Bearer ${token}` } })
          .catch(() => {})
      }
    },

    /** Borra la cuenta y todo lo suyo (pide la contraseña actual) y cierra la sesión local. */
    async deleteAccount(currentPassword: string) {
      await apiClient.delete('/user', { data: { current_password: currentPassword } })
      this.clearSession()
    },

    async fetchSessions(): Promise<DeviceSession[]> {
      const { data } = await apiClient.get('/user/sessions')
      return data.data
    },

    async closeSession(id: number) {
      await apiClient.delete(`/user/sessions/${id}`)
    },

    /** Todas menos la de este dispositivo. */
    async closeOtherSessions() {
      await apiClient.delete('/user/sessions')
    },

    /** Todo lo guardado de la cuenta, en el JSON que se descarga. */
    async exportData(): Promise<unknown> {
      const { data } = await apiClient.get('/user/export')
      return data
    },

    async updateProfile(payload: UpdateProfilePayload) {
      const { data } = await apiClient.put('/user', payload)
      this.user = data.user
    },

    async updatePassword(payload: UpdatePasswordPayload) {
      await apiClient.put('/user/password', payload)
    },

    /** Returns the backend's own status message (already in the right
     * language) rather than a fixed string, so the view can show it as is. */
    async forgotPassword(email: string): Promise<string> {
      const { data } = await apiClient.post('/forgot-password', { email })
      return data.message
    },

    async resetPassword(payload: ResetPasswordPayload): Promise<string> {
      const { data } = await apiClient.post('/reset-password', payload)
      return data.message
    },

    /** Returns the backend's own status message, so the view can show it as is. */
    async resendVerificationEmail(): Promise<string> {
      const { data } = await apiClient.post('/email/verification-notification')
      return data.message
    },

    /** Restores `user` from a token already in storage (e.g. after a page reload). */
    async fetchCurrentUser() {
      if (!this.token) {
        return
      }

      // Atajo: la petición de arranque (lib/bootstrap.ts) ya trae el usuario. Sin ella
      // (no se pidió, falló o ya se usó) se pide como siempre.
      const bootstrap = await takeBootstrap('user')
      if (bootstrap) {
        this.user = bootstrap.user
        return
      }

      try {
        const { data } = await apiClient.get('/user')
        this.user = data
      } catch (err) {
        // Solo un 401 (token caducado o revocado) acaba con la sesión. Sin red, con
        // un 5xx o durante un arranque en frío el token sigue siendo válido: borrarlo
        // obligaba a volver a escribir la contraseña (imposible estando sin conexión).
        if (isAxiosError(err) && err.response?.status === 401) {
          this.clearSession()
        }
      }
    },

    setSession(user: User, token: string) {
      this.user = user
      this.token = token
      storeToken(token)
    },

    /** Logging out (or a 401 auto-logout, see api.ts's own interceptor)
     * only ever clears *this* store's own state - without also resetting
     * games/plays/friends here, whoever's collection/history/friend
     * requests were already loaded in memory stayed there. A next user
     * registering or logging in on the same tab (never possible without
     * going through this first - see the router's guestOnly guard) would
     * briefly see the previous
     * account's data until something forced a refetch, since all three
     * stores' own loaded-guards (games/plays' onMounted checks,
     * friends' watcher in App.vue) only fetch when not already
     * `loaded`. $reset() (built into Pinia's Options API stores) puts
     * each back to its own initial state() exactly as if the tab had
     * just been opened. */
    clearSession() {
      this.user = null
      this.token = null
      clearStoredToken()
      resetBootstrap()
      useBggImportStore().cancel()
      useBggImportStore().$reset()
      useGamesStore().$reset()
      usePlaysStore().$reset()
      useFriendsStore().$reset()
      // El enlace público y el detalle de un amigo también eran de esta cuenta:
      // sin esto, la siguiente cuenta de la misma pestaña veía el enlace de la
      // anterior (con botón de copiar) y sus listas de amigo.
      useShareLinkStore().$reset()
      useListFiltersStore().$reset()
      useFriendDetailStore().$reset()
      try {
        storage.removeItem('ludodex_pending_bgg_import')
      } catch {
        // sin acceso al almacenamiento: nada que limpiar
      }
    },
  },
})
