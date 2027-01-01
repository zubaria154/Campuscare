<script setup>
import { ref } from 'vue'
import { useRouter } from 'vue-router'
import BellIcon from './BellIcon.vue'
import { useNotificationStore } from '../stores/notifications'
import { useReportDraftStore } from '../stores/reportDraft'
import { useSessionStore } from '../stores/session'

const session = useSessionStore()
const router = useRouter()
const draft = useReportDraftStore()
const inbox = useNotificationStore()
const busy = ref(false)
const roles = { student: 'Student', staff: 'Staff', admin: 'Admin' }

async function signOut() {
  busy.value = true
  await session.signOut()
  draft.reset()
  await router.push({ name: 'sign-in' })
  busy.value = false
}
</script>

<template>
  <header class="border-b border-edge bg-white">
    <div
      class="mx-auto flex min-h-16 max-w-6xl flex-wrap items-center gap-x-1 gap-y-1 px-4 sm:gap-x-4 py-2 sm:px-8"
    >
      <RouterLink to="/" class="mr-auto flex min-h-11 items-center gap-2 font-bold">
        <span
          class="grid h-7 w-9 place-items-center rounded bg-ink text-xs text-white"
          aria-hidden="true"
          >CC</span
        >
        <span :class="{ 'max-sm:sr-only': session.signedIn }">CampusCare</span>
      </RouterLink>
      <template v-if="session.signedIn">
        <nav aria-label="Main" class="flex items-center gap-1">
          <RouterLink
            :to="{ name: 'reports' }"
            class="flex min-h-11 items-center rounded px-2 text-sm sm:px-3 font-semibold text-muted hover:bg-tint aria-[current=page]:bg-tint aria-[current=page]:text-ink"
            >{{ session.user.role === 'student' ? 'My reports' : 'Issues' }}</RouterLink
          >
          <RouterLink
            :to="{ name: 'notifications' }"
            class="flex min-h-11 items-center rounded px-2 text-sm sm:px-3 font-semibold text-muted hover:bg-tint aria-[current=page]:bg-tint aria-[current=page]:text-ink gap-2"
          >
            <BellIcon class="sm:hidden" />
            <span class="max-sm:sr-only">Notifications</span>
            <span
              v-if="inbox.unread"
              class="rounded-full bg-action px-2 py-0.5 text-xs text-white tabular-nums"
              >{{ inbox.unread > 99 ? '99+' : inbox.unread
              }}<span class="sr-only"> unread</span></span
            >
          </RouterLink>
        </nav>
        <span class="hidden rounded bg-line px-2.5 py-1 text-sm sm:inline">{{
          roles[session.user.role]
        }}</span>
        <button
          type="button"
          class="min-h-11 rounded px-2 text-sm sm:px-3 font-semibold text-muted hover:bg-tint"
          :disabled="busy"
          @click="signOut"
        >
          Sign out
        </button>
      </template>
      <span v-else class="text-xs font-semibold text-muted">Campus services portal</span>
    </div>
  </header>
</template>
