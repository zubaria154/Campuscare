<script setup>
import { ref, onMounted } from 'vue'
import { api, useSession } from './session'
defineOptions({ name: 'StudentAccounts' })
const admin = useSession().user.role === 'admin'
const actions = { pending: 'Approve', active: 'Disable', disabled: 'Restore' }
const status = ref('pending'),
  page = ref(null),
  busy = ref(false),
  error = ref(''),
  notice = ref('')
async function load(number = 1) {
  busy.value = true
  error.value = ''
  page.value = null
  try {
    page.value = (
      await api.get('/api/v1/students', { params: { status: status.value, page: number } })
    ).data
  } catch {
    error.value = 'Could not load student accounts.'
  } finally {
    busy.value = false
  }
}
onMounted(() => {
  if (admin) load()
})
async function review(student) {
  const action = actions[status.value]
  if (!window.confirm(action + ' the account for ' + student.email + '?')) return
  busy.value = true
  notice.value = ''
  try {
    await api.patch('/api/v1/students/' + student.id, { action: action.toLowerCase() })
    notice.value = 'Account updated.'
    await load(
      page.value.data.length === 1
        ? Math.max(1, page.value.current_page - 1)
        : page.value.current_page,
    )
  } catch {
    error.value = 'Could not update the account. Refresh the list.'
  } finally {
    busy.value = false
  }
}
function filterAccounts() {
  notice.value = ''
  return load()
}
</script>
<template>
  <p v-if="!admin" role="alert">Administrator access required.</p>
  <section v-else>
    <h1>Student accounts</h1>
    <label
      >Account status<select
        v-model="status"
        :disabled="busy"
        class="form-select"
        @change="filterAccounts"
      >
        <option value="pending">Pending approval</option>
        <option value="active">Active</option>
        <option value="disabled">Disabled</option>
      </select></label
    >
    <p v-if="notice" role="status">{{ notice }}</p>
    <p v-if="error" role="alert">
      {{ error }} <button class="btn btn-link" @click="load()">Refresh</button>
    </p>
    <p v-if="busy">Loading…</p>
    <template v-if="page">
      <p v-if="!page.data.length">No accounts in this group.</p>
      <article v-for="student in page.data" :key="student.id" class="card p-3 mb-3 text-break">
        <strong>{{ student.name }}</strong>
        <p>{{ student.email }}</p>
        <button
          :disabled="busy"
          class="btn align-self-start"
          :class="status === 'active' ? 'btn-outline-danger' : 'btn-success'"
          @click="review(student)"
        >
          {{ actions[status] }}
        </button>
      </article>
      <nav v-if="page.last_page > 1" class="d-flex justify-content-between">
        <button
          :disabled="busy || page.current_page === 1"
          class="btn btn-outline-success"
          @click="load(page.current_page - 1)"
        >
          Previous
        </button>
        <button
          :disabled="busy || page.current_page === page.last_page"
          class="btn btn-outline-success"
          @click="load(page.current_page + 1)"
        >
          Next
        </button>
      </nav>
    </template>
  </section>
</template>
