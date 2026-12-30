<script setup>
import { ref, watch } from 'vue'
import { api } from './session'
import { unread, revision } from './live'
defineOptions({ name: 'NotificationInbox' })
const labels = {
  feedback: 'Student feedback',
  submitted: 'New report',
  assigned: 'Technician assigned',
  acknowledged: 'Report acknowledged',
  in_progress: 'Repair started',
  resolved: 'Repair resolved',
  closed: 'Report closed',
  comment: 'New comment',
  internal: 'New internal note',
  edited: 'Report edited',
  moderated: 'Comment removed',
  unavailable: 'No longer available',
}
const page = ref(1),
  items = ref(null),
  error = ref(''),
  busy = ref(false)
let sequence = 0
async function load() {
  const turn = ++sequence
  error.value = ''
  try {
    const { data } = await api.get('/api/v1/notifications', { params: { page: page.value } })
    if (turn !== sequence) return
    unread.value = data.unread
    items.value = data.items
  } catch {
    error.value = 'Could not load notifications. Try again.'
  }
}
watch([page, revision], load, { immediate: true })
async function mark(id) {
  busy.value = true
  try {
    await api.patch('/api/v1/notifications/' + id)
    await load()
  } catch {
    error.value = 'Unable to mark notifications as read.'
  } finally {
    busy.value = false
  }
}
</script>
<template>
  <section>
    <div class="d-flex justify-content-between flex-wrap align-items-center mb-3">
      <h1>Notifications</h1>
      <button class="btn btn-outline-success" :disabled="busy || !unread" @click="mark('all')">
        Mark all as read
      </button>
    </div>
    <p v-if="error" role="alert">
      {{ error }} <button class="btn btn-link" @click="load">Retry</button>
    </p>
    <p v-else-if="!items">Loading notifications…</p>
    <template v-if="items">
      <p v-if="!items.data.length" class="card p-4">No notifications yet.</p>
      <article
        v-for="n in items.data"
        :key="n.id"
        class="card p-3 mb-2 text-break"
        :class="{ 'border-success': !n.read_at }"
      >
        <div>
          <strong>{{ labels[n.event] }}</strong>
          <span v-if="!n.read_at" class="badge text-bg-success">Unread</span>
        </div>
        <RouterLink v-if="n.issue_id" :to="'/issues/' + n.issue_id">{{ n.title }}</RouterLink>
        <span v-else>{{ n.title }}</span>
        <time class="text-secondary small" :datetime="n.created_at">{{
          new Date(n.created_at).toLocaleString('en-GB')
        }}</time>
        <button
          v-if="!n.read_at"
          class="btn btn-link align-self-start px-0"
          :disabled="busy"
          @click="mark(n.id)"
        >
          Mark as read
        </button>
      </article>
      <nav
        v-if="items.last_page > 1"
        class="d-flex justify-content-between"
        aria-label="Notification pages"
      >
        <button :disabled="page === 1" class="btn btn-outline-success" @click="page--">
          Newer
        </button>
        <button :disabled="page >= items.last_page" class="btn btn-outline-success" @click="page++">
          Older
        </button>
      </nav>
    </template>
  </section>
</template>
