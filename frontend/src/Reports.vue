<script setup>
import { revision } from './live'
import { reactive, ref, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api, useSession } from './session'
defineOptions({ name: 'IssueList' })
const session = useSession(),
  route = useRoute(),
  router = useRouter()
const labels = { student: 'My reports', staff: 'Assigned work orders', admin: 'All work orders' }
const statuses = ['submitted', 'acknowledged', 'assigned', 'in_progress', 'resolved', 'closed']
const defaults = {
  q: '',
  status: '',
  priority: '',
  category_id: '',
  location: '',
  date: '',
  sort: 'newest',
}
const form = reactive({ ...defaults })
const filtersOpen = ref(
  Object.keys(defaults).some(
    (key) => key !== 'q' && route.query[key] && route.query[key] !== defaults[key],
  ),
)
const results = ref(null),
  categories = ref([]),
  error = ref(''),
  categoryError = ref(false),
  retry = ref(0)
onMounted(async () => {
  try {
    categories.value = (await api.get('/api/v1/categories')).data
  } catch {
    categoryError.value = true
  }
})
watch(
  [() => route.fullPath, retry, revision],
  async (_, prev, cleanup) => {
    const controller = new AbortController()
    cleanup(() => controller.abort())
    const background = prev?.length && prev[0] === route.fullPath && prev[1] === retry.value
    if (!background) results.value = null
    error.value = ''
    const params = {}
    for (const key of Object.keys(defaults)) {
      const applied = typeof route.query[key] === 'string' ? route.query[key] : defaults[key]
      if (!background) form[key] = applied
      if (applied) params[key] = applied
    }
    params.page = route.query.page || 1
    try {
      const response = await api.get('/api/v1/issues', { params, signal: controller.signal })
      if (!controller.signal.aborted) results.value = response.data
    } catch (e) {
      if (!controller.signal.aborted)
        error.value =
          e.response?.status === 422
            ? 'Check your filters or reset them.'
            : 'Could not load reports. Try again or sign in again.'
    }
  },
  { immediate: true },
)
function search() {
  const query = Object.fromEntries(Object.entries(form).filter(([, v]) => v))
  router.push({ path: '/issues', query })
}
function reset() {
  Object.assign(form, defaults)
  router.push('/issues')
}
function go(page) {
  router.push({ path: '/issues', query: { ...route.query, page } })
}
</script>
<template>
  <h1>{{ labels[session.user.role] }}</h1>
  <form class="finder" @submit.prevent="search">
    <div class="search-row">
      <label class="search-box"
        ><span class="visually-hidden">Search reports</span
        ><input
          v-model.trim="form.q"
          type="search"
          maxlength="100"
          :placeholder="session.user.role === 'student' ? 'Search reports' : 'Search work orders'"
          class="form-control"
      /></label>
      <button
        type="button"
        class="btn btn-outline-success"
        aria-controls="filters"
        :aria-expanded="filtersOpen"
        @click="filtersOpen = !filtersOpen"
      >
        Filters {{ filtersOpen ? '−' : '+' }}
      </button>
      <button class="btn btn-success">Apply filters</button>
      <button type="button" class="btn btn-link" @click="reset">Reset</button>
    </div>
    <div v-show="filtersOpen" id="filters" class="row gx-3">
      <label class="col-sm-4"
        >Location<input
          v-model.trim="form.location"
          maxlength="100"
          placeholder="Building, floor or room"
          class="form-control"
      /></label>
      <label class="col-sm-4"
        >Status<select v-model="form.status" class="form-select">
          <option value="">All statuses</option>
          <option v-for="s in statuses" :key="s" :value="s">
            {{ s[0].toUpperCase() + s.slice(1).replaceAll('_', ' ') }}
          </option>
        </select></label
      >
      <label class="col-sm-4"
        >Priority<select v-model="form.priority" class="form-select">
          <option value="">All priorities</option>
          <option value="high">High</option>
          <option value="medium">Medium</option>
          <option value="low">Low</option>
        </select></label
      >
      <label class="col-sm-4"
        >Category<select v-model="form.category_id" class="form-select">
          <option value="">All categories</option>
          <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name }}</option></select
        ><span v-if="categoryError" role="alert">Categories unavailable.</span></label
      >
      <label class="col-sm-4"
        >Submitted on (UTC)<input v-model="form.date" type="date" class="form-control"
      /></label>
      <label class="col-sm-4"
        >Sort by<select v-model="form.sort" class="form-select">
          <option value="newest">Newest first</option>
          <option value="oldest">Oldest first</option>
          <option value="priority">Highest priority</option>
        </select></label
      >
    </div>
  </form>
  <div v-if="error" role="alert">
    {{ error }} <button class="btn btn-outline-success" @click="retry++">Retry</button>
  </div>
  <p v-else-if="!results" role="status">Loading reports…</p>
  <section v-else aria-label="Search results">
    <p v-if="!results.data.length" role="status">No reports found.</p>
    <p v-else role="status">
      {{ results.meta.from }}–{{ results.meta.to }} of {{ results.meta.total }}
    </p>
    <article v-for="item in results.data" :key="item.id" class="ticket">
      <strong class="ticket-id">#{{ item.id }}</strong>
      <div class="ticket-info">
        <h2>
          <RouterLink class="link-dark" :to="'/issues/' + item.id">{{ item.title }}</RouterLink>
        </h2>
        <div>
          {{ item.location_building }} · Floor {{ item.location_floor }} · {{ item.location_room }}
        </div>
        <small class="text-secondary"
          ><span class="text-capitalize">{{ item.priority }} priority</span>
          <time v-if="item.created_at" :datetime="item.created_at">
            · {{ new Date(item.created_at).toLocaleString('en-GB') }}</time
          >
        </small>
      </div>
      <span class="ticket-status" :class="{ current: item.status === 'in_progress' }">{{
        item.status.replaceAll('_', ' ')
      }}</span>
      <span class="ticket-arrow" aria-hidden="true">View <span>→</span></span>
    </article>
    <nav
      v-if="results.meta.last_page > 1 || results.meta.current_page > 1"
      aria-label="Report pages"
      class="d-flex justify-content-between"
    >
      <button
        class="btn btn-outline-success"
        :disabled="results.meta.current_page <= 1"
        @click="go(Math.min(results.meta.current_page - 1, results.meta.last_page))"
      >
        Previous
      </button>
      <button
        class="btn btn-outline-success"
        :disabled="results.meta.current_page >= results.meta.last_page"
        @click="go(results.meta.current_page + 1)"
      >
        Next
      </button>
    </nav>
  </section>
</template>
