<script setup>
import { ref, onMounted } from 'vue'
import { api, useSession } from './session'
defineOptions({ name: 'ServiceDirectory' })
const admin = useSession().user.role === 'admin'
const kind = ref('departments'),
  entries = ref({ departments: [], categories: [] })
const defaultHours = ref(48)
const error = ref(''),
  notice = ref(''),
  busy = ref(false),
  form = ref({})
function reset(item = {}) {
  form.value = {
    name: '',
    slas_hours: defaultHours.value,
    default_priority: 'medium',
    is_active: true,
    ...item,
  }
  form.value.is_active = !!form.value.is_active
}
async function run(change) {
  if (busy.value) return
  error.value = notice.value = ''
  busy.value = true
  try {
    if (change) {
      await change()
      notice.value = 'Directory updated.'
    }
    defaultHours.value = (await api.get('/api/v1/operations/settings')).data.hours
    reset()
    entries.value = (await api.get('/api/v1/directory')).data
  } catch (e) {
    error.value = e.response?.data?.message || 'Could not load the directory. Try again.'
  } finally {
    busy.value = false
  }
}
onMounted(() => {
  if (admin) run()
})
function save() {
  const { id, name, slas_hours, default_priority, is_active } = form.value
  const data =
    kind.value === 'departments' ? { name, slas_hours } : { name, default_priority, is_active }
  const url = '/api/v1/' + kind.value
  run(() => (id ? api.put(url + '/' + id, data) : api.post(url, data)))
}
function remove(item) {
  if (window.confirm('Remove ' + item.name + ' from the directory?'))
    run(() => api.delete('/api/v1/' + kind.value + '/' + item.id))
}
function prepareEntry(item) {
  reset(item)
  error.value = ''
  notice.value = ''
}
</script>
<template>
  <p v-if="!admin" role="alert">Administrator access required.</p>
  <section v-else>
    <h1>Service directory</h1>
    <p v-if="busy" role="status">Loading directory…</p>
    <fieldset :disabled="busy">
      <label
        >Manage<select v-model="kind" class="form-select" @change="prepareEntry()">
          <option value="departments">Departments</option>
          <option value="categories">Categories</option>
        </select></label
      >
      <form class="card p-3 mb-3" @submit.prevent="save">
        <h2 class="fs-5">
          {{ form.id ? 'Edit' : 'Add' }} {{ kind === 'departments' ? 'department' : 'category' }}
        </h2>
        <label
          >Name<input v-model.trim="form.name" class="form-control" maxlength="100" required
        /></label>
        <label v-if="kind === 'departments'"
          >Service target (hours)<input
            v-model.number="form.slas_hours"
            class="form-control"
            type="number"
            min="1"
            max="8760"
            required
        /></label>
        <template v-else>
          <label
            >Default priority<select v-model="form.default_priority" class="form-select">
              <option value="low">Low</option>
              <option value="medium">Medium</option>
              <option value="high">High</option>
            </select></label
          >
          <label
            ><input v-model="form.is_active" type="checkbox" /> Available for new reports</label
          >
        </template>
        <div>
          <button class="btn btn-success">{{ form.id ? 'Save changes' : 'Add entry' }}</button>
          <button v-if="form.id" type="button" class="btn btn-link" @click="reset()">Cancel</button>
        </div>
      </form>
      <p v-if="notice" role="status">{{ notice }}</p>
      <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
      <article v-for="item in entries[kind]" :key="kind + item.id" class="card p-3 mb-2 text-break">
        <strong>{{ item.name }}</strong>
        <p>
          {{
            kind === 'departments'
              ? item.slas_hours + ' hours'
              : item.default_priority + ' priority · ' + (item.is_active ? 'Active' : 'Inactive')
          }}
        </p>
        <div>
          <button class="btn btn-outline-success" @click="prepareEntry(item)">Edit</button>
          <button class="btn btn-outline-danger ms-2" @click="remove(item)">Remove</button>
        </div>
      </article>
    </fieldset>
  </section>
</template>
