<script setup>
import { onMounted, ref } from 'vue'
import { api, useSession } from './session'
defineOptions({ name: 'CampusOperations' })
const admin = useSession().user.role === 'admin'
const tab = ref('accounts'),
  busy = ref(false),
  notice = ref(''),
  error = ref(''),
  result = ref(null)
const departments = ref([]),
  query = ref(''),
  hours = ref(48),
  selected = ref(null),
  password = ref('')
const root = '/api/v1/operations/'
async function run(task) {
  if (busy.value) return
  busy.value = true
  notice.value = ''
  error.value = ''
  try {
    await task()
  } catch (e) {
    error.value = e.response?.data?.message || 'Request failed. Try again.'
  } finally {
    busy.value = false
    password.value = ''
  }
}
async function fetchPage(page = 1) {
  selected.value = null
  const response = await api.get(root + tab.value, { params: { page, q: query.value } })
  if (tab.value === 'settings') hours.value = response.data.hours
  else result.value = response.data
}
function changeTab(name) {
  tab.value = name
  result.value = null
  query.value = ''
  run(() => fetchPage())
}
onMounted(() => {
  if (admin)
    run(async () => {
      departments.value = (await api.get('/api/v1/departments')).data
      await fetchPage()
    })
})
function save() {
  run(async () => {
    if (tab.value === 'settings') {
      await api.put(root + 'settings', { hours: hours.value })
      notice.value = 'Default service target saved.'
      return
    }
    const { id, role, department_id } = selected.value
    await api.patch(root + 'accounts/' + id, {
      role,
      department_id: role === 'staff' ? department_id : null,
      current_password: password.value,
    })
    await fetchPage(result.value.current_page)
    notice.value = 'Account updated. Ask the user to sign in again.'
  })
}
function cancelAccess() {
  selected.value = null
  password.value = ''
}
function editAccess(item) {
  selected.value = { ...item }
  password.value = ''
  error.value = ''
  notice.value = ''
}
</script>
<template>
  <p v-if="!admin" role="alert">Administrator access required.</p>
  <section v-else>
    <h1>Administration</h1>
    <fieldset :disabled="busy">
      <div class="d-flex flex-wrap mb-3 gap-2">
        <button
          v-for="(name, key) in {
            accounts: 'Access roles',
            audit: 'Audit log',
            settings: 'Settings',
          }"
          :key="key"
          class="btn"
          :class="tab === key ? 'btn-success' : 'btn-outline-success'"
          @click="changeTab(key)"
        >
          {{ name }}
        </button>
      </div>
      <p v-if="busy">Loading…</p>
      <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
      <p v-if="notice" class="alert alert-success" role="status">{{ notice }}</p>
      <form v-if="tab === 'settings'" class="card p-3" @submit.prevent="save">
        <label
          >Default service target for new departments (hours)<input
            v-model.number="hours"
            type="number"
            min="1"
            max="8760"
            class="form-control"
            required
        /></label>
        <button class="btn btn-success">Save settings</button>
      </form>
      <template v-else-if="result">
        <form
          v-if="tab === 'accounts'"
          class="d-flex mb-3 gap-2"
          @submit.prevent="run(() => fetchPage())"
        >
          <input
            v-model.trim="query"
            type="search"
            class="form-control"
            aria-label="Search accounts"
            placeholder="Name or email"
            maxlength="100"
          />
          <button class="btn btn-outline-success">Search</button>
        </form>
        <p v-if="!result.data.length">No records found.</p>
        <article v-for="item in result.data" :key="item.id" class="card p-3 mb-2 text-break">
          <template v-if="tab === 'accounts'">
            <strong>{{ item.name }} · {{ item.role }}</strong
            ><span>{{ item.email }}</span>
            <form v-if="selected?.id === item.id" class="mt-3" @submit.prevent="save">
              <label
                >Role<select v-model="selected.role" class="form-select">
                  <option value="student">Student</option>
                  <option value="staff">Maintenance staff</option>
                  <option value="admin">Administrator</option>
                </select></label
              >
              <label v-if="selected.role === 'staff'"
                >Department<select v-model="selected.department_id" class="form-select" required>
                  <option :value="null" disabled>Choose a department</option>
                  <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
                </select></label
              >
              <label
                >Your administrator password<input
                  v-model="password"
                  type="password"
                  autocomplete="current-password"
                  class="form-control"
                  required
              /></label>
              <button class="btn btn-success">Confirm role change</button>
              <button type="button" class="btn btn-link" @click="cancelAccess">Cancel</button>
            </form>
            <button v-else class="btn btn-link align-self-start ps-0" @click="editAccess(item)">
              Edit access
            </button>
          </template>
          <template v-else>
            <strong>{{ item.action }}</strong
            ><small>{{ item.name || 'System' }} · {{ item.created_at }} UTC</small>
            <span class="small">{{ item.details }}</span>
          </template>
        </article>
        <div v-if="result.last_page > 1" class="d-flex justify-content-between">
          <button
            class="btn btn-link"
            :disabled="result.current_page === 1"
            @click="run(() => fetchPage(result.current_page - 1))"
          >
            Previous
          </button>
          <button
            class="btn btn-link"
            :disabled="result.current_page === result.last_page"
            @click="run(() => fetchPage(result.current_page + 1))"
          >
            Next
          </button>
        </div>
      </template>
    </fieldset>
  </section>
</template>
