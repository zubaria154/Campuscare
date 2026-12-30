<script setup>
import RepairJourney from './RepairJourney.vue'
import Rating from './Rating.vue'
import RepairPanel from './RepairPanel.vue'
defineOptions({ name: 'StudentReport' })
import { reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, useSession } from './session'
const session = useSession()
const route = useRoute(),
  router = useRouter()
const fields = {
  title: 'Title',
  location_building: 'Building',
  location_floor: 'Floor',
  location_room: 'Room or area',
}
const form = reactive({ priority: 'medium', category_id: '' })
const editing = ref(false),
  photo = ref(null),
  preview = ref(''),
  photoError = ref(''),
  saved = ref(false)
watch(photo, (file, old, cleanup) => {
  const url = file ? URL.createObjectURL(file) : ''
  preview.value = url
  cleanup(() => {
    if (url) URL.revokeObjectURL(url)
  })
})
function selectPhoto(event) {
  const file = event.target.files[0]
  photoError.value = ''
  photo.value = null
  if (!file) return
  if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 5242880) {
    event.target.value = ''
    photoError.value = 'Select a JPEG, PNG or WebP file up to 5 MB.'
    return
  }
  photo.value = file
}
const issue = ref(null),
  categories = ref([]),
  busy = ref(false),
  error = ref('')
watch(
  () => route.params.id,
  async (id, old, cleanup) => {
    const abort = new AbortController()
    cleanup(() => abort.abort())
    issue.value = null
    error.value = ''
    editing.value = false
    saved.value = false
    photo.value = null
    photoError.value = ''
    Object.assign(form, {
      title: '',
      description: '',
      location_building: '',
      location_floor: '',
      location_room: '',
      priority: 'medium',
      category_id: '',
    })
    try {
      const res = await api.get(
        id ? '/api/v1/issues/' + encodeURIComponent(id) : '/api/v1/categories',
        { signal: abort.signal },
      )
      if (id) issue.value = res.data.data
      else categories.value = res.data
    } catch {
      if (!abort.signal.aborted)
        error.value = 'Cannot load this page. Check access or sign in again.'
    }
  },
  { immediate: true },
)
function choosePriority() {
  if (!editing.value)
    form.priority =
      categories.value.find((c) => c.id === form.category_id)?.default_priority || 'medium'
}
async function edit() {
  const current = issue.value
  busy.value = true
  error.value = ''
  saved.value = false
  try {
    const result = await api.get('/api/v1/categories')
    if (current !== issue.value) return
    categories.value = result.data
    for (const key of Object.keys(form)) form[key] = current[key]
    editing.value = true
  } catch {
    error.value = 'Could not load categories. Try again.'
  } finally {
    busy.value = false
  }
}
async function remove() {
  const current = issue.value
  if (
    busy.value ||
    !window.confirm('Delete report #' + current.id + '? It will disappear from the report list.')
  )
    return
  busy.value = true
  error.value = ''
  try {
    await api.delete('/api/v1/issues/' + current.id)
    if (current === issue.value) await router.replace('/issues')
  } catch {
    error.value = 'Could not delete this report. Refresh and try again.'
  } finally {
    busy.value = false
  }
}
async function submit() {
  if (busy.value || photoError.value) return
  busy.value = true
  error.value = ''
  const path = route.path
  try {
    if (editing.value) {
      const result = await api.put('/api/v1/issues/' + issue.value.id, form)
      if (path !== route.path) return
      Object.assign(issue.value, result.data.data)
      editing.value = false
      saved.value = true
    } else {
      let data = form
      if (photo.value) {
        data = new FormData()
        for (const [key, value] of Object.entries(form)) data.append(key, value)
        data.append('photo', photo.value)
      }
      const res = await api.post('/api/v1/issues', data)
      if (path === route.path) await router.push('/issues/' + res.data.data.id)
    }
  } catch (e) {
    error.value = e.response?.data?.errors
      ? Object.values(e.response.data.errors).flat().join(' ')
      : e.response?.status === 413
        ? 'The image is too large. Choose a smaller file.'
        : 'Unable to save. Check your reports before retrying.'
  } finally {
    busy.value = false
  }
}
function onUnavailable() {
  issue.value = null
  error.value = 'This report is no longer available.'
}
function cancelEdit() {
  editing.value = false
  error.value = ''
}
</script>
<template>
  <section class="card p-4">
    <p v-if="error" role="alert" class="alert alert-danger">{{ error }}</p>
    <template v-if="route.params.id && !editing">
      <div v-if="issue">
        <p class="text-success text-uppercase">
          Report #{{ issue.id }} · {{ issue.status.replaceAll('_', ' ') }}
        </p>
        <h1>{{ issue.title }}</h1>
        <RepairJourney :issue="issue" :student="session.user.role === 'student'" />
        <p>
          {{ issue.location_building }} · Floor {{ issue.location_floor }} ·
          {{ issue.location_room }}
        </p>
        <p v-if="saved" class="alert alert-success" role="status">Report updated.</p>
        <p class="text-break">{{ issue.description }}</p>
        <p class="text-capitalize">Priority: {{ issue.priority }}</p>
        <img
          v-for="item in issue.photos"
          :key="item.id"
          :src="item.url"
          alt="Report attachment"
          class="img-fluid rounded mb-3"
          style="max-height: 440px; object-fit: contain"
          @error="error = 'Photo unavailable. Reload the page to renew access.'"
        />
        <div>
          <button
            v-if="issue.can_edit"
            class="btn btn-outline-success"
            :disabled="busy"
            @click="edit"
          >
            Edit report
          </button>
          <button
            v-if="issue.can_delete"
            class="btn btn-outline-danger"
            :disabled="busy"
            @click="remove"
          >
            Delete report
          </button>
        </div>
        <h2 class="fs-5 mt-4">Status history</h2>
        <ol class="list-unstyled">
          <li
            v-for="(event, index) in issue.history"
            :key="index"
            class="border-start border-success ps-3 py-2"
          >
            <strong class="text-capitalize">{{ event.new_status.replaceAll('_', ' ') }}</strong>
            <time class="ms-2 text-secondary small" :datetime="event.created_at">{{
              new Date(event.created_at).toLocaleString('en-GB')
            }}</time>
            <p v-if="event.note" class="text-break mb-0">Internal note · {{ event.note }}</p>
          </li>
        </ol>
        <Rating :key="issue.id" :issue="issue" @rated="issue.review = $event" />
        <RepairPanel
          @unavailable="onUnavailable"
          :key="issue.id"
          :issue="issue"
          @updated="Object.assign(issue, $event)"
        />
      </div>
      <RouterLink v-if="session.user.role === 'student'" to="/">Report another issue</RouterLink>
    </template>
    <form v-else class="report-form" @submit.prevent="submit">
      <h1 class="mb-4">{{ editing ? 'Edit report' : 'Report an issue' }}</h1>
      <label
        :class="{ 'report-form__place': key !== 'title' }"
        v-for="(label, key) in fields"
        :key="key"
        >{{ label
        }}<input
          v-model.trim="form[key]"
          class="form-control"
          required
          :maxlength="key === 'title' ? 100 : 255"
      /></label>
      <label class="report-form__choice"
        >Category<select
          v-model="form.category_id"
          @change="choosePriority"
          class="form-select"
          required
        >
          <option value="" disabled>Choose a category</option>
          <option v-for="item in categories" :key="item.id" :value="item.id">
            {{ item.name }}
          </option>
        </select></label
      >
      <label class="report-form__choice"
        >Priority<select v-model="form.priority" class="form-select">
          <option value="low">Low</option>
          <option value="medium">Medium</option>
          <option value="high">High</option>
        </select></label
      >
      <label
        >Description<textarea
          v-model.trim="form.description"
          class="form-control"
          rows="3"
          maxlength="5000"
          required
        ></textarea>
      </label>
      <template v-if="!editing">
        <label
          >Photo (optional)<input
            class="form-control"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            @change="selectPhoto"
          />
          <small>One JPEG, PNG or WebP image up to 5 MB and 8192 × 8192 pixels.</small>
        </label>
        <p v-if="photoError" role="alert" class="text-danger">{{ photoError }}</p>
        <div v-if="preview" class="mb-3">
          <img
            :src="preview"
            class="img-fluid rounded"
            style="max-height: 200px"
            alt="Selected photo"
          />
        </div>
      </template>
      <button class="btn btn-success" :disabled="busy || !categories.length || !!photoError">
        {{ editing ? 'Save changes' : 'Submit report' }}
      </button>
      <button
        v-if="editing"
        class="btn btn-link"
        type="button"
        :disabled="busy"
        @click="cancelEdit"
      >
        Cancel
      </button>
    </form>
  </section>
</template>
