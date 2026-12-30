<script setup>
import { onMounted, reactive, ref } from 'vue'
import { api, useSession } from './session'
defineOptions({ name: 'AccountProfile' })
const session = useSession()
const { name, email, phone, department_id, role } = session.user
const form = reactive({ name, email, phone, current_password: '' })
if (role === 'student') form.department_id = department_id
const departments = ref([]),
  error = ref(''),
  saved = ref(false),
  busy = ref(false),
  loaded = ref(false)
onMounted(async () => {
  try {
    departments.value = (await api.get('/api/v1/departments')).data
    loaded.value = true
  } catch {
    error.value = 'Could not load departments. Reload to try again.'
  }
})
async function save() {
  saved.value = false
  busy.value = true
  error.value = ''
  try {
    const data = { ...form }
    if (data.email === session.user.email) delete data.current_password
    session.user = (await api.patch('/api/v1/me', data)).data
    form.email = session.user.email
    saved.value = true
  } catch (e) {
    error.value = e.response?.data?.errors
      ? Object.values(e.response.data.errors).flat().join(' ')
      : 'Unable to save your profile.'
  } finally {
    busy.value = false
    form.current_password = ''
  }
}
</script>
<template>
  <form class="card p-4" @submit.prevent="save" @input="saved = false">
    <h1>My profile</h1>
    <p class="text-capitalize text-secondary">{{ role }} account</p>
    <fieldset :disabled="busy">
      <label
        >Full name<input
          v-model.trim="form.name"
          class="form-control"
          autocomplete="name"
          maxlength="100"
          required
      /></label>
      <label
        >Email<input
          v-model.trim="form.email"
          class="form-control"
          type="email"
          autocomplete="email"
          required
      /></label>
      <label v-if="form.email !== session.user.email"
        >Current password to change email<input
          v-model="form.current_password"
          class="form-control"
          type="password"
          autocomplete="current-password"
          required
      /></label>
      <label
        >Phone (optional)<input
          v-model.trim="form.phone"
          type="tel"
          autocomplete="tel"
          class="form-control"
          maxlength="25"
      /></label>
      <label v-if="role === 'student'"
        >Department (optional)
        <select v-model="form.department_id" class="form-select" :disabled="!loaded">
          <option :value="null">None</option>
          <option v-for="d in departments" :key="d.id" :value="d.id">{{ d.name }}</option>
        </select>
      </label>
      <p v-else>
        Department: {{ departments.find((d) => d.id === department_id)?.name || 'Unassigned' }}
      </p>
      <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
      <p v-if="saved" class="alert alert-success" role="status">Profile saved.</p>
      <button class="btn btn-success" :disabled="!loaded">Save changes</button>
    </fieldset>
  </form>
</template>
