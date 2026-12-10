import { defineStore } from 'pinia'

export interface Toast {
  id: number
  kind: 'success' | 'error' | 'info'
  message: string
}

let seq = 0

/** Notifications globales, restituées dans une zone aria-live (App.vue). */
export const useNotifyStore = defineStore('notify', {
  state: () => ({ toasts: [] as Toast[], announcement: '' }),
  actions: {
    push(kind: Toast['kind'], message: string, timeout = 6000) {
      const id = ++seq
      this.toasts.push({ id, kind, message })
      if (timeout > 0) setTimeout(() => this.dismiss(id), timeout)
    },
    success(message: string) {
      this.push('success', message)
    },
    error(message: string) {
      this.push('error', message, 10000)
    },
    info(message: string) {
      this.push('info', message)
    },
    dismiss(id: number) {
      this.toasts = this.toasts.filter((t) => t.id !== id)
    },
    /** Annonce discrète (changement de page, chargement…). */
    announce(message: string) {
      this.announcement = ''
      setTimeout(() => (this.announcement = message), 50)
    },
  },
})
