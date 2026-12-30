<script setup>
import { computed, ref, watch } from 'vue'
import { api, useSession } from './session'
import { revision } from './live'
defineOptions({ name: 'RepairDashboard' })
const role = useSession().user.role
const days = ref(0),
  data = ref(null),
  error = ref(''),
  busy = ref(false),
  retry = ref(0)
const statuses = ['submitted', 'acknowledged', 'assigned', 'in_progress', 'resolved', 'closed']
const groups = computed(() => {
  if (!data.value) return []
  const list = [
    {
      title: 'Work by status',
      key: 'status',
      rows: statuses.map((s) => ({
        id: s,
        label: s.replaceAll('_', ' '),
        qty: data.value.statuses[s] || 0,
      })),
    },
  ]
  if (role === 'admin')
    list.push(
      { title: 'By category', key: 'category_id', rows: data.value.categories },
      { title: 'By building', key: 'location', rows: data.value.buildings },
    )
  return list
})
const metrics = computed(() => {
  const d = data.value
  return [
    ['All reports', d.total, role === 'staff' ? 'Assigned to you' : 'Across campus'],
    ['Open', d.open, 'Awaiting resolution'],
    ['Resolved', d.resolved, 'Includes closed reports'],
    [
      'Average repair time',
      d.mean_hours === null ? '—' : d.mean_hours + ' h',
      d.measured + ' timed repairs',
    ],
    ['On time', d.sla === null ? '—' : d.sla + '%', d.met + ' of ' + d.eligible + ' with targets'],
    ['Student rating', d.rating === null ? '—' : d.rating + ' / 5', d.rating_count + ' reviews'],
  ]
})
watch(
  [days, revision, retry],
  async (next, old, cleanup) => {
    if (role === 'student') return
    const controller = new AbortController()
    cleanup(() => controller.abort())
    error.value = ''
    busy.value = true
    if (next[0] !== old?.[0]) data.value = null
    try {
      const r = await api.get('/api/v1/dashboard', {
        params: { days: days.value },
        signal: controller.signal,
      })
      if (!controller.signal.aborted) data.value = r.data
    } catch {
      if (!controller.signal.aborted) {
        data.value = null
        error.value = 'Could not load the dashboard.'
      }
    } finally {
      if (!controller.signal.aborted) busy.value = false
    }
  },
  { immediate: true },
)
</script>
<template>
  <p v-if="role === 'student'" role="alert">Staff access required.</p>
  <section v-else :aria-busy="busy" class="overview">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
      <h1>{{ role === 'staff' ? 'My maintenance dashboard' : 'Campus dashboard' }}</h1>
      <label class="small mb-0"
        >Reports submitted
        <select v-model.number="days" class="form-select">
          <option :value="0">All time</option>
          <option v-for="n in [7, 30, 90]" :key="n" :value="n">Last {{ n }} days</option>
        </select>
      </label>
    </div>
    <p v-if="error" role="alert">
      {{ error }} <button class="btn btn-link" @click="retry++">Retry</button>
    </p>
    <p v-else-if="!data">Loading metrics…</p>
    <template v-if="data">
      <div class="row g-2 mb-3">
        <div v-for="[label, value, detail] in metrics" :key="label" class="col-6 col-md-4">
          <div class="card h-100 p-3">
            <span class="small fw-semibold">{{ label }}</span>
            <strong class="fs-3 text-success">{{ value }}</strong
            ><small class="text-secondary">{{ detail }}</small>
          </div>
        </div>
      </div>
      <details class="mb-4 small">
        <summary>How are these figures calculated?</summary>
        <p class="mt-2">
          Dates use UTC. Repair time runs from submission to resolution. On-time repairs meet the
          department target saved at assignment. Records without valid times or targets are excluded
          from the corresponding average or percentage. A dash means no eligible data.
        </p>
      </details>
      <section class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap">
          <h2 class="fs-5">Open work by priority</h2>
          <RouterLink to="/issues?sort=priority">All work orders</RouterLink>
        </div>
        <p v-if="!data.queue.length" class="mt-2">No open work in this period.</p>
        <RouterLink
          v-for="job in data.queue"
          :key="job.id"
          :to="'/issues/' + job.id"
          class="overview__job border-top py-3 d-flex align-items-center gap-3 text-decoration-none"
        >
          <span
            class="badge text-capitalize"
            :class="
              job.priority === 'high'
                ? 'text-bg-danger'
                : job.priority === 'medium'
                  ? 'text-bg-warning'
                  : 'text-bg-secondary'
            "
            >{{ job.priority }}</span
          >
          <span class="text-break flex-grow-1"
            ><strong>{{ job.title }}</strong
            ><small class="d-block text-secondary"
              >#{{ job.id }} · {{ job.location_building }} · {{ job.location_room }} ·
              {{ job.status.replaceAll('_', ' ') }}</small
            ></span
          >
          <span aria-hidden="true">→</span>
        </RouterLink>
      </section>
      <section v-for="g in groups" :key="g.key" class="card p-3 mb-3">
        <h2 class="fs-5 mb-3">{{ g.title }}</h2>
        <p v-if="!g.rows.length">No reports in this period.</p>
        <div v-for="r in g.rows" :key="r.label" class="mb-3">
          <div class="d-flex justify-content-between gap-2 text-break">
            <span class="text-capitalize">{{ r.label }}</span
            ><strong>{{ r.qty }}</strong>
          </div>
          <div class="overview__track mt-1" aria-hidden="true">
            <div :style="{ width: (data.total ? (100 * r.qty) / data.total : 0) + '%' }"></div>
          </div>
        </div>
      </section>
    </template>
  </section>
</template>
<style scoped>
.overview__track {
  background: #e8e8eb;
  border-radius: 8px;
  overflow: hidden;
}
.overview__track div {
  background: #ce0010;
  height: 10px;
  border-radius: 8px;
}
.overview__job {
  color: #19191d;
}
.overview__job:hover strong,
.overview__job:focus strong {
  text-decoration: underline;
}
</style>
