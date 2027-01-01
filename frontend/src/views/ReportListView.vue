<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useSessionStore } from '../stores/session'
import { issueCode, priorityLabel } from '../utils/issues'

const session = useSessionStore()
const { role } = session.user ?? { role: 'student' }
const route = useRoute()
const router = useRouter()

const headings = {
  student: ['CAMPUSCARE · ANALYTICS', 'My reports dashboard', 'Track the issues you’ve reported.'],
  staff: ['CAMPUSCARE · ANALYTICS', 'Assigned issues dashboard', 'Repairs assigned to you.'],
  admin: ['CAMPUSCARE · ANALYTICS', 'Campus issues dashboard', 'Every report across campus.'],
}
const heading = headings[role] ?? headings.student

const result = ref(null)
const message = ref('')
const busy = ref(false)
const search = ref('')
const statusFilter = ref('all')
const categoryFilter = ref('')
const sidebarOpen = ref(false)
const isDark = ref(document.documentElement.dataset.theme === 'dark')

const page = computed(() => Math.max(1, Number.parseInt(route.query.page, 10) || 1))
let latest = 0

function applyTheme(dark) {
  isDark.value = dark
  document.documentElement.dataset.theme = dark ? 'dark' : 'light'
}

function toggleTheme() {
  applyTheme(!isDark.value)
}

let prevBodyOverflow = ''
onMounted(() => {
  prevBodyOverflow = document.body.style.overflow
  document.body.style.overflow = 'hidden'
  applyTheme(isDark.value)
})

onBeforeUnmount(() => {
  document.body.style.overflow = prevBodyOverflow
})

async function load() {
  const turn = ++latest
  busy.value = true
  message.value = ''
  try {
    const { data } = await api.get('/issues', { params: { page: page.value } })
    if (turn === latest) result.value = data
  } catch (error) {
    if (turn === latest) message.value = readError(error).message
  } finally {
    if (turn === latest) busy.value = false
  }
}
watch(page, load, { immediate: true })

const rows = computed(() => result.value?.data ?? [])
const normStatus = (s) => String(s || '').toLowerCase()

const counts = computed(() => {
  const submitted = rows.value.filter((r) => normStatus(r.status).includes('submit')).length
  const inProgress = rows.value.filter((r) => normStatus(r.status).includes('progress')).length
  const resolved = rows.value.filter((r) => normStatus(r.status).includes('resolv')).length
  const closed = rows.value.filter((r) => normStatus(r.status).includes('clos')).length
  const total = result.value?.meta?.total ?? rows.value.length
  const attention = rows.value.filter(
    (r) => normStatus(r.priority) === 'high' && !normStatus(r.status).includes('clos'),
  ).length
  const done = resolved + closed
  const rate = total ? Math.round((done / total) * 100) : 0
  return { total, submitted, inProgress, resolved, closed, attention, done, rate }
})

const spotlightIssue = computed(
  () => rows.value.find((r) => normStatus(r.priority) === 'high') ?? rows.value[0] ?? null,
)

const categoryBreakdown = computed(() => {
  const map = new Map()
  for (const r of rows.value) {
    const key = r.category || 'General'
    map.set(key, (map.get(key) || 0) + 1)
  }
  const entries = [...map.entries()].sort((a, b) => b[1] - a[1])
  const max = entries[0]?.[1] || 1
  return entries.map(([name, count]) => ({ name, count, pct: Math.round((count / max) * 100) }))
})

const filteredRows = computed(() =>
  rows.value.filter((r) => {
    const matchesStatus =
      statusFilter.value === 'all' || normStatus(r.status).includes(statusFilter.value)
    const matchesCat = !categoryFilter.value || r.category === categoryFilter.value
    const q = search.value.trim().toLowerCase()
    const matchesQuery =
      !q ||
      String(r.title || '')
        .toLowerCase()
        .includes(q) ||
      String(r.category || '')
        .toLowerCase()
        .includes(q) ||
      issueCode(r.id).toLowerCase().includes(q)
    return matchesStatus && matchesCat && matchesQuery
  }),
)

const donutStyle = computed(() => {
  const t = Math.max(1, rows.value.length)
  const p1 = (counts.value.submitted / t) * 100
  const p2 = p1 + (counts.value.inProgress / t) * 100
  const p3 = p2 + (counts.value.resolved / t) * 100
  return {
    background: `conic-gradient(
      var(--cc-amber) 0% ${p1}%,
      var(--cc-accent) ${p1}% ${p2}%,
      var(--cc-moss) ${p2}% ${p3}%,
      rgba(110, 97, 88, 0.35) ${p3}% 100%
    )`,
  }
})

const pageLink = (number) => ({ name: 'reports', query: number > 1 ? { page: number } : {} })
const detailLink = (issue) => ({ name: 'report', params: { id: issue.id } })

function signOut() {
  session.clear?.()
  router.push({ name: 'login' }).catch(() => {})
}
</script>

<template>
  <div class="cc-shell" :data-theme="isDark ? 'dark' : 'light'">
    <div class="cc-backdrop" aria-hidden="true">
      <span class="cc-orb cc-orb-1" />
      <span class="cc-orb cc-orb-2" />
      <span class="cc-orb cc-orb-3" />
      <span class="cc-orb cc-orb-4" />
    </div>

    <div class="cc-layout">
      <!-- Floating Collapsible Pill Sidebar -->
      <aside class="cc-rail" :class="{ 'is-open': sidebarOpen }" aria-label="Primary navigation">
        <button
          type="button"
          class="cc-rail-toggle"
          :aria-expanded="sidebarOpen"
          :aria-label="sidebarOpen ? 'Collapse sidebar' : 'Expand sidebar'"
          @click="sidebarOpen = !sidebarOpen"
        >
          <span class="cc-chevron" :class="{ 'is-open': sidebarOpen }">›</span>
        </button>

        <nav class="cc-rail-group">
          <RouterLink :to="{ name: 'reports' }" class="cc-rail-item is-active" title="Dashboard">
            <span class="cc-rail-icon" aria-hidden="true">
              <svg
                viewBox="0 0 24 24"
                width="18"
                height="18"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <rect x="3" y="12" width="4" height="8" rx="1" />
                <rect x="10" y="7" width="4" height="13" rx="1" />
                <rect x="17" y="4" width="4" height="16" rx="1" />
              </svg>
            </span>
            <span class="cc-rail-label">Dashboard</span>
          </RouterLink>

          <RouterLink
            v-if="role === 'student'"
            :to="{ name: 'report-new' }"
            class="cc-rail-item"
            title="Submit Issue"
          >
            <span class="cc-rail-icon text-xl leading-none" aria-hidden="true">+</span>
            <span class="cc-rail-label">Submit Issue</span>
          </RouterLink>

          <button
            type="button"
            class="cc-rail-item"
            title="Reset Filters"
            @click="
              statusFilter = 'all'
              categoryFilter = ''
              search = ''
            "
          >
            <span class="cc-rail-icon" aria-hidden="true">
              <svg
                viewBox="0 0 24 24"
                width="18"
                height="18"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <rect x="4" y="4" width="6" height="6" rx="1.5" />
                <rect x="14" y="4" width="6" height="6" rx="1.5" />
                <rect x="4" y="14" width="6" height="6" rx="1.5" />
                <rect x="14" y="14" width="6" height="6" rx="1.5" />
              </svg>
            </span>
            <span class="cc-rail-label">All Reports</span>
          </button>
        </nav>

        <div class="cc-rail-footer">
          <button type="button" class="cc-rail-item" title="Refresh" @click="load">
            <span class="cc-rail-icon" aria-hidden="true">
              <svg
                viewBox="0 0 24 24"
                width="18"
                height="18"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9" />
                <path d="M13.73 21a2 2 0 0 1-3.46 0" />
              </svg>
            </span>
            <span class="cc-rail-label">Refresh</span>
          </button>

          <button type="button" class="cc-rail-item" title="Toggle Theme" @click="toggleTheme">
            <span class="cc-rail-icon" aria-hidden="true">
              <svg
                viewBox="0 0 24 24"
                width="18"
                height="18"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <circle cx="12" cy="12" r="3" />
                <path
                  d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"
                />
              </svg>
            </span>
            <span class="cc-rail-label">{{ isDark ? 'Bright Mode' : 'Dark Mode' }}</span>
          </button>

          <div class="cc-rail-divider" />

          <button type="button" class="cc-avatar-pill" title="Sign out" @click="signOut">
            <span class="cc-avatar">AN</span>
            <span class="cc-rail-meta">
              <strong>{{ session.user?.name || 'Campus User' }}</strong>
              <small class="capitalize">{{ role }} · Sign out</small>
            </span>
          </button>
        </div>
      </aside>

      <!-- Main Dashboard Content -->
      <main class="cc-main space-y-5">
        <header
          class="cc-glass flex flex-wrap items-center justify-between gap-4 rounded-[28px] px-6 py-4"
        >
          <div>
            <p class="text-[11px] font-bold tracking-[0.14em] cc-muted">{{ heading[0] }}</p>
            <h1 class="text-2xl font-extrabold tracking-tight cc-ink">{{ heading[1] }}</h1>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <label class="cc-search">
              <span class="sr-only">Search reports</span>
              <input
                v-model="search"
                type="search"
                placeholder="Search reports..."
                class="w-40 bg-transparent text-sm outline-none sm:w-56"
              />
            </label>

            <button type="button" class="cc-mode-pill" :aria-pressed="isDark" @click="toggleTheme">
              <span>{{ isDark ? 'Dark' : 'Bright' }}</span>
              <span class="cc-mode-knob" :class="{ 'is-dark': isDark }" />
            </button>

            <BaseButton v-if="role === 'student'" class="cc-cta" :to="{ name: 'report-new' }">
              + Report issue
            </BaseButton>
          </div>
        </header>

        <div v-if="message" class="cc-glass rounded-3xl p-5" role="alert">
          <p class="font-medium cc-danger">{{ message }}</p>
          <BaseButton class="mt-4" outline @click="load">Try again</BaseButton>
        </div>

        <p v-else-if="!result" role="status" class="cc-glass rounded-3xl p-5 cc-muted">
          Loading reports…
        </p>

        <template v-else>
          <section class="grid gap-4 md:grid-cols-2" aria-label="Key metrics">
            <article class="cc-glass rounded-3xl p-5">
              <div class="flex items-center justify-between text-xs font-semibold cc-muted">
                <span>Total Reports</span>
                <span>All time</span>
              </div>
              <p class="mt-2 text-3xl font-extrabold tabular-nums cc-ink">{{ counts.total }}</p>
              <div class="cc-track mt-4">
                <div class="cc-fill" style="width: 100%; background: var(--cc-accent)" />
              </div>
            </article>

            <article class="cc-glass rounded-3xl p-5">
              <div class="flex items-center justify-between text-xs font-semibold cc-muted">
                <span>Needs Attention</span>
                <span class="cc-tag-high">High</span>
              </div>
              <p class="mt-2 text-3xl font-extrabold tabular-nums cc-danger">
                {{ counts.attention }}
              </p>
              <div class="cc-track mt-4">
                <div
                  class="cc-fill"
                  :style="{
                    width: `${Math.min(100, (counts.attention / Math.max(1, counts.total)) * 100)}%`,
                    background: 'var(--cc-terracotta)',
                  }"
                />
              </div>
            </article>

            <article class="cc-glass rounded-3xl p-5">
              <div class="flex items-center justify-between text-xs font-semibold cc-muted">
                <span>In Progress</span>
                <span class="cc-moss">• Live</span>
              </div>
              <p class="mt-2 text-3xl font-extrabold tabular-nums cc-ink">
                {{ counts.inProgress }}
              </p>
              <div class="cc-track mt-4">
                <div
                  class="cc-fill"
                  :style="{
                    width: `${Math.min(100, (counts.inProgress / Math.max(1, counts.total)) * 100)}%`,
                    background: 'var(--cc-accent)',
                  }"
                />
              </div>
            </article>

            <article class="cc-glass rounded-3xl p-5">
              <div class="flex items-center justify-between text-xs font-semibold cc-muted">
                <span>Resolution Rate</span>
                <span>{{ counts.done }} of {{ counts.total }}</span>
              </div>
              <p class="mt-2 text-3xl font-extrabold tabular-nums cc-ink">{{ counts.rate }}%</p>
              <div class="cc-track mt-4">
                <div
                  class="cc-fill"
                  :style="{ width: `${counts.rate}%`, background: 'var(--cc-moss)' }"
                />
              </div>
            </article>
          </section>

          <section class="grid gap-4 lg:grid-cols-3" aria-label="Analytics overview">
            <article class="cc-glass rounded-3xl p-5">
              <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold cc-ink">Status Breakdown</h2>
                <button
                  type="button"
                  class="text-xs cc-muted hover:underline"
                  @click="statusFilter = 'all'"
                >
                  Click to filter
                </button>
              </div>
              <div class="mt-4 flex items-center gap-6">
                <div class="cc-donut" :style="donutStyle">
                  <div class="cc-donut-hole" />
                </div>
                <ul class="flex-1 space-y-2 text-xs">
                  <li class="flex cursor-pointer justify-between" @click="statusFilter = 'submit'">
                    <span><i class="cc-dot" style="background: var(--cc-amber)" />Submitted</span>
                    <strong class="tabular-nums">{{ counts.submitted }}</strong>
                  </li>
                  <li
                    class="flex cursor-pointer justify-between"
                    @click="statusFilter = 'progress'"
                  >
                    <span
                      ><i class="cc-dot" style="background: var(--cc-accent)" />In Progress</span
                    >
                    <strong class="tabular-nums">{{ counts.inProgress }}</strong>
                  </li>
                  <li class="flex cursor-pointer justify-between" @click="statusFilter = 'resolv'">
                    <span><i class="cc-dot" style="background: var(--cc-moss)" />Resolved</span>
                    <strong class="tabular-nums">{{ counts.resolved }}</strong>
                  </li>
                  <li class="flex cursor-pointer justify-between" @click="statusFilter = 'clos'">
                    <span><i class="cc-dot" style="background: var(--cc-muted)" />Closed</span>
                    <strong class="tabular-nums">{{ counts.closed }}</strong>
                  </li>
                </ul>
              </div>
            </article>

            <article class="cc-glass rounded-3xl p-5">
              <div class="flex items-center justify-between">
                <h2 class="text-sm font-bold cc-ink">Issues by Category</h2>
                <button
                  type="button"
                  class="text-xs font-semibold cc-accent hover:underline"
                  @click="categoryFilter = ''"
                >
                  Reset
                </button>
              </div>
              <div class="mt-4 space-y-3 text-xs">
                <div
                  v-for="cat in categoryBreakdown"
                  :key="cat.name"
                  class="cursor-pointer"
                  @click="categoryFilter = categoryFilter === cat.name ? '' : cat.name"
                >
                  <div class="mb-1 flex justify-between">
                    <span class="cc-ink">{{ cat.name }}</span>
                    <strong class="tabular-nums cc-ink">{{ cat.count }}</strong>
                  </div>
                  <div class="cc-track">
                    <div
                      class="cc-fill"
                      :style="{ width: `${cat.pct}%`, background: 'var(--cc-accent)' }"
                    />
                  </div>
                </div>
              </div>
            </article>

            <article
              v-if="spotlightIssue"
              class="cc-glass flex flex-col justify-between rounded-3xl p-5"
            >
              <div>
                <div class="flex items-center justify-between text-[11px] font-bold">
                  <span class="cc-danger">HIGH PRIORITY · LIVE</span>
                  <span class="cc-muted">{{ issueCode(spotlightIssue.id) }}</span>
                </div>
                <h2 class="mt-2 text-base font-extrabold cc-ink">{{ spotlightIssue.title }}</h2>
                <p class="mt-1 line-clamp-2 text-xs cc-muted">{{ spotlightIssue.description }}</p>
              </div>
              <RouterLink
                class="cc-inspect mt-4 inline-flex w-full items-center justify-center rounded-full py-2.5 text-xs font-semibold"
                :to="detailLink(spotlightIssue)"
              >
                Inspect Issue →
              </RouterLink>
            </article>
          </section>

          <section :aria-busy="busy" class="cc-glass rounded-3xl p-5" aria-label="Recent reports">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
              <div>
                <h2 class="text-base font-extrabold cc-ink">Recent Reports</h2>
                <p class="text-xs cc-muted">
                  Showing {{ filteredRows.length }} of {{ rows.length }} reports
                </p>
              </div>

              <div class="flex flex-wrap gap-1.5 text-xs">
                <button
                  v-for="tab in [
                    ['all', `All (${rows.length})`],
                    ['submit', `Submitted (${counts.submitted})`],
                    ['progress', `In Progress (${counts.inProgress})`],
                    ['resolv', `Resolved (${counts.resolved})`],
                    ['clos', `Closed (${counts.closed})`],
                  ]"
                  :key="tab[0]"
                  type="button"
                  class="cc-filter-pill"
                  :class="{ 'is-active': statusFilter === tab[0] }"
                  @click="statusFilter = tab[0]"
                >
                  {{ tab[1] }}
                </button>
              </div>
            </div>

            <div class="overflow-x-auto">
              <table class="w-full border-collapse text-sm">
                <thead>
                  <tr
                    class="border-b border-[var(--cc-border)] text-left text-[11px] uppercase tracking-wider cc-muted"
                  >
                    <th class="py-3 pr-4 font-semibold">Issue</th>
                    <th class="px-3 py-3 font-semibold">Title</th>
                    <th class="px-3 py-3 font-semibold">Category</th>
                    <th class="px-3 py-3 font-semibold">Priority</th>
                    <th class="py-3 pl-3 font-semibold">Status</th>
                  </tr>
                </thead>
                <tbody>
                  <tr
                    v-for="issue in filteredRows"
                    :key="issue.id"
                    class="border-b border-[var(--cc-border)]/60 last:border-none"
                  >
                    <td class="py-3.5 pr-4 font-semibold tabular-nums cc-ink">
                      {{ issueCode(issue.id) }}
                    </td>
                    <td class="px-3 py-3.5 font-medium cc-ink">
                      <RouterLink class="hover:underline" :to="detailLink(issue)">
                        {{ issue.title }}
                      </RouterLink>
                    </td>
                    <td class="px-3 py-3.5 cc-muted">{{ issue.category }}</td>
                    <td
                      class="px-3 py-3.5 font-semibold"
                      :class="normStatus(issue.priority) === 'high' ? 'cc-danger' : 'cc-ink'"
                    >
                      {{ priorityLabel(issue.priority) }}
                    </td>
                    <td class="py-3.5 pl-3">
                      <StatusBadge :status="issue.status" />
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>

            <nav
              v-if="result.meta"
              aria-label="Report pages"
              class="mt-4 flex flex-wrap items-center justify-between gap-3 text-xs cc-muted"
            >
              <span>
                Showing {{ result.meta.from }}–{{ result.meta.to }} of
                {{ result.meta.total }} reports
              </span>
              <span class="flex items-center gap-3">
                <RouterLink
                  v-if="page > 1"
                  class="cc-accent font-semibold hover:underline"
                  :to="pageLink(page - 1)"
                >
                  Previous
                </RouterLink>
                <strong class="cc-ink"
                  >Page {{ result.meta.current_page }} of {{ result.meta.last_page }}</strong
                >
                <RouterLink
                  v-if="page < result.meta.last_page"
                  class="cc-accent font-semibold hover:underline"
                  :to="pageLink(page + 1)"
                >
                  Next
                </RouterLink>
              </span>
            </nav>
          </section>
        </template>
      </main>
    </div>
  </div>
</template>

<style scoped>
.cc-shell {
  --cc-bg: #faf2e8;
  --cc-glass: rgba(250, 242, 232, 0.88);
  --cc-border: rgba(110, 97, 88, 0.2);
  --cc-ink: #1e2524;
  --cc-muted: #6e6158;
  --cc-accent: #1b4948;
  --cc-terracotta: #a64b3a;
  --cc-amber: #c28149;
  --cc-sand: #d49d6b;
  --cc-moss: #2e6f40;
  --cc-control-bg: rgba(255, 255, 255, 0.78);
  --cc-control-border: rgba(110, 97, 88, 0.28);
  --cc-orb-1: rgba(166, 75, 58, 0.24);
  --cc-orb-2: rgba(194, 129, 73, 0.22);
  --cc-orb-3: rgba(212, 157, 107, 0.24);
  --cc-orb-4: rgba(27, 73, 72, 0.26);

  position: fixed;
  inset: 0;
  z-index: 40;
  overflow-y: auto;
  overflow-x: hidden;
  color: var(--cc-ink);
  background: var(--cc-bg);
}

.cc-shell[data-theme='dark'] {
  --cc-bg: #151a19;
  --cc-glass: rgba(30, 37, 36, 0.84);
  --cc-border: rgba(250, 242, 232, 0.16);
  --cc-ink: #faf2e8;
  --cc-muted: #cbbba9;
  --cc-accent: #4f8a87;
  --cc-terracotta: #d4725e;
  --cc-amber: #dca068;
  --cc-sand: #b88456;
  --cc-moss: #4ea869;
  --cc-control-bg: rgba(250, 242, 232, 0.14);
  --cc-control-border: rgba(250, 242, 232, 0.25);
  --cc-orb-1: rgba(166, 75, 58, 0.28);
  --cc-orb-2: rgba(194, 129, 73, 0.2);
  --cc-orb-3: rgba(46, 111, 64, 0.22);
  --cc-orb-4: rgba(27, 73, 72, 0.42);
}

.cc-backdrop {
  position: fixed;
  inset: 0;
  pointer-events: none;
  z-index: 0;
  overflow: hidden;
}

.cc-orb {
  position: absolute;
  border-radius: 999px;
  filter: blur(88px);
}

.cc-orb-1 {
  width: 50vw;
  height: 50vw;
  left: -14vw;
  top: -12vw;
  background: var(--cc-orb-1);
}

.cc-orb-2 {
  width: 46vw;
  height: 46vw;
  left: 32vw;
  top: -18vw;
  background: var(--cc-orb-2);
}

.cc-orb-3 {
  width: 42vw;
  height: 42vw;
  right: -12vw;
  top: 6vw;
  background: var(--cc-orb-3);
}

.cc-orb-4 {
  width: 52vw;
  height: 52vw;
  right: -10vw;
  bottom: -24vw;
  background: var(--cc-orb-4);
}

.cc-layout {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: flex-start;
  gap: 1.5rem;
  min-height: 100vh;
  padding: 1.25rem;
}

.cc-rail {
  position: sticky;
  top: 1.25rem;
  width: 72px;
  height: calc(100vh - 2.5rem);
  flex-shrink: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  padding: 1rem 0;
  border-radius: 999px;
  background: var(--cc-glass);
  border: 1px solid var(--cc-border);
  backdrop-filter: blur(20px);
  -webkit-backdrop-filter: blur(20px);
  box-shadow: 0 14px 36px rgba(30, 37, 36, 0.12);
  transition:
    width 220ms ease,
    border-radius 220ms ease,
    padding 220ms ease;
}

.cc-rail.is-open {
  width: 224px;
  align-items: stretch;
  border-radius: 32px;
  padding: 1.1rem 0.85rem;
}

.cc-rail-toggle {
  position: absolute;
  top: 68px;
  right: -15px;
  transform: translateY(-50%);
  z-index: 2;
  width: 30px;
  height: 30px;
  border-radius: 999px;
  display: grid;
  place-items: center;
  background: var(--cc-glass);
  border: 1px solid var(--cc-control-border);
  color: var(--cc-ink);
  box-shadow: 0 6px 18px rgba(30, 37, 36, 0.16);
  cursor: pointer;
}

.cc-chevron {
  display: block;
  font-size: 1.15rem;
  line-height: 1;
  transform: translateX(0.5px);
  transition: transform 200ms ease;
}
.cc-chevron.is-open {
  transform: rotate(180deg);
}

.cc-rail-group,
.cc-rail-footer {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.55rem;
  width: 100%;
}

.cc-rail.is-open .cc-rail-group,
.cc-rail.is-open .cc-rail-footer {
  align-items: stretch;
}

.cc-rail-item {
  width: 48px;
  height: 48px;
  margin-inline: auto;
  display: grid;
  place-items: center;
  padding: 0;
  border-radius: 999px;
  color: var(--cc-muted);
  font-size: 0.85rem;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  transition:
    background-color 150ms ease,
    color 150ms ease;
}

.cc-rail.is-open .cc-rail-item {
  width: 100%;
  margin-inline: 0;
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 0.75rem;
  padding: 0 0.9rem;
}

.cc-rail-item.is-active {
  background: color-mix(in srgb, var(--cc-accent) 16%, transparent);
  color: var(--cc-accent);
  border: 1px solid color-mix(in srgb, var(--cc-accent) 34%, transparent);
}

.cc-rail-item:not(.is-active):hover {
  background: color-mix(in srgb, var(--cc-ink) 8%, transparent);
  color: var(--cc-ink);
}

.cc-rail-icon {
  width: 20px;
  height: 20px;
  display: grid;
  place-items: center;
  flex-shrink: 0;
}

.cc-rail-label,
.cc-rail-meta {
  display: none;
}

.cc-rail.is-open .cc-rail-label,
.cc-rail.is-open .cc-rail-meta {
  display: flex;
}

.cc-rail-divider {
  width: 34px;
  height: 1px;
  margin: 0.25rem auto;
  background: var(--cc-border);
}

.cc-rail.is-open .cc-rail-divider {
  width: 100%;
}

.cc-avatar-pill {
  width: 48px;
  height: 48px;
  margin-inline: auto;
  display: grid;
  place-items: center;
  padding: 0;
  border-radius: 999px;
  text-align: left;
  color: var(--cc-ink);
  cursor: pointer;
}

.cc-rail.is-open .cc-avatar-pill {
  width: 100%;
  height: auto;
  margin-inline: 0;
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 0.65rem;
  padding: 0.25rem 0.5rem 0.25rem 0.25rem;
}

.cc-avatar {
  width: 44px;
  height: 44px;
  flex-shrink: 0;
  border-radius: 999px;
  display: grid;
  place-items: center;
  font-size: 0.82rem;
  font-weight: 800;
  background: color-mix(in srgb, var(--cc-amber) 24%, var(--cc-glass));
  color: var(--cc-terracotta);
  border: 1px solid color-mix(in srgb, var(--cc-terracotta) 32%, transparent);
}

.cc-rail-meta {
  flex-direction: column;
  line-height: 1.2;
}
.cc-rail-meta strong {
  font-size: 0.82rem;
}
.cc-rail-meta small {
  font-size: 0.72rem;
  color: var(--cc-muted);
}

.cc-main {
  flex: 1;
  min-width: 0;
}

.cc-glass {
  background: var(--cc-glass);
  border: 1px solid var(--cc-border);
  backdrop-filter: blur(18px);
  -webkit-backdrop-filter: blur(18px);
  box-shadow: 0 12px 30px rgba(30, 37, 36, 0.08);
}

.cc-search {
  display: inline-flex;
  align-items: center;
  min-height: 42px;
  padding: 0 1rem;
  border-radius: 999px;
  background: var(--cc-control-bg);
  border: 1px solid var(--cc-control-border);
  box-shadow: inset 0 1px 2px rgba(0, 0, 0, 0.06);
}

.cc-search input {
  color: var(--cc-ink);
}

.cc-search input::placeholder {
  color: var(--cc-muted);
}

.cc-mode-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.55rem;
  min-height: 42px;
  padding: 0 0.9rem;
  border-radius: 999px;
  font-size: 0.78rem;
  font-weight: 700;
  background: var(--cc-control-bg);
  border: 1px solid var(--cc-control-border);
  color: var(--cc-ink);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
  cursor: pointer;
}

.cc-mode-knob {
  width: 14px;
  height: 14px;
  border-radius: 999px;
  background: var(--cc-amber);
  transition:
    transform 150ms ease,
    background-color 150ms ease;
}
.cc-mode-knob.is-dark {
  background: var(--cc-accent);
}

.cc-cta {
  min-height: 42px;
  padding: 0 1.35rem !important;
  border-radius: 14px !important;
  font-weight: 700 !important;
  background: var(--cc-accent) !important;
  color: #faf2e8 !important;
  border: 1px solid color-mix(in srgb, #ffffff 24%, transparent) !important;
  box-shadow: 0 8px 22px color-mix(in srgb, var(--cc-accent) 44%, transparent);
}

.cc-inspect {
  background: var(--cc-accent);
  color: #faf2e8;
  border: 1px solid color-mix(in srgb, #ffffff 22%, transparent);
  box-shadow: 0 8px 20px color-mix(in srgb, var(--cc-accent) 38%, transparent);
}

.cc-tag-high {
  padding: 0.15rem 0.5rem;
  border-radius: 999px;
  background: rgba(166, 75, 58, 0.14);
  color: var(--cc-terracotta);
}

.cc-track {
  height: 6px;
  border-radius: 999px;
  background: rgba(30, 37, 36, 0.12);
  overflow: hidden;
}

.cc-shell[data-theme='dark'] .cc-track {
  background: rgba(250, 242, 232, 0.14);
}

.cc-fill {
  height: 100%;
  border-radius: 999px;
  transition: width 250ms ease;
}

.cc-donut {
  position: relative;
  width: 88px;
  height: 88px;
  border-radius: 999px;
  flex-shrink: 0;
}

.cc-donut-hole {
  position: absolute;
  inset: 15px;
  border-radius: 999px;
  background: var(--cc-glass);
}

.cc-dot {
  display: inline-block;
  width: 8px;
  height: 8px;
  border-radius: 999px;
  margin-right: 6px;
}

.cc-filter-pill {
  padding: 0.35rem 0.75rem;
  border-radius: 999px;
  font-weight: 600;
  color: var(--cc-muted);
  border: 1px solid transparent;
}

.cc-filter-pill.is-active {
  background: var(--cc-accent);
  color: #faf2e8;
}

.cc-ink {
  color: var(--cc-ink);
}
.cc-muted {
  color: var(--cc-muted);
}
.cc-accent {
  color: var(--cc-accent);
}
.cc-moss {
  color: var(--cc-moss);
}
.cc-danger {
  color: var(--cc-terracotta);
}

@media (max-width: 768px) {
  .cc-layout {
    flex-direction: column;
  }
  .cc-rail {
    position: static;
    width: 100%;
    height: auto;
    flex-direction: row;
    padding: 0.5rem 0.75rem;
    border-radius: 28px;
  }
  .cc-rail-toggle,
  .cc-rail-divider {
    display: none;
  }
  .cc-rail-group,
  .cc-rail-footer {
    flex-direction: row;
    align-items: center;
    width: auto;
  }
}
/* === 1. Keyframes === */
@keyframes ccFadeUp {
  from {
    opacity: 0;
    transform: translateY(14px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes ccFillBar {
  from {
    transform: scaleX(0);
  }
  to {
    transform: scaleX(1);
  }
}

@keyframes ccDonutSpinIn {
  from {
    opacity: 0;
    transform: scale(0.84) rotate(-65deg);
  }
  to {
    opacity: 1;
    transform: scale(1) rotate(0deg);
  }
}

@keyframes ccLivePulse {
  0%,
  100% {
    opacity: 1;
    transform: scale(1);
  }
  50% {
    opacity: 0.45;
    transform: scale(0.92);
  }
}

/* === 2. KPI Cards (staggered entrance + hover lift) === */
section[aria-label='Key metrics'] > article {
  opacity: 0;
  animation: ccFadeUp 0.5s cubic-bezier(0.22, 1, 0.36, 1) forwards;
  transition:
    transform 220ms ease,
    box-shadow 220ms ease,
    border-color 220ms ease;
}

section[aria-label='Key metrics'] > article:nth-child(1) {
  animation-delay: 0.05s;
}
section[aria-label='Key metrics'] > article:nth-child(2) {
  animation-delay: 0.12s;
}
section[aria-label='Key metrics'] > article:nth-child(3) {
  animation-delay: 0.19s;
}
section[aria-label='Key metrics'] > article:nth-child(4) {
  animation-delay: 0.26s;
}

section[aria-label='Key metrics'] > article:hover,
section[aria-label='Analytics overview'] > article:hover {
  transform: translateY(-3px);
  box-shadow: 0 18px 36px rgba(30, 37, 36, 0.14);
  border-color: color-mix(in srgb, var(--cc-accent) 32%, var(--cc-border));
}

/* Pulsing "• Live" text */
section[aria-label='Key metrics'] .cc-moss {
  display: inline-block;
  animation: ccLivePulse 2s ease-in-out infinite;
}

/* === 3. Progress Bars (KPI + Category fill from left) === */
.cc-fill {
  transform-origin: left center;
  animation: ccFillBar 0.85s cubic-bezier(0.22, 1, 0.36, 1) both;
  transition:
    width 450ms cubic-bezier(0.22, 1, 0.36, 1),
    filter 180ms ease;
}

section[aria-label='Key metrics'] > article:nth-child(1) .cc-fill {
  animation-delay: 0.18s;
}
section[aria-label='Key metrics'] > article:nth-child(2) .cc-fill {
  animation-delay: 0.26s;
}
section[aria-label='Key metrics'] > article:nth-child(3) .cc-fill {
  animation-delay: 0.34s;
}
section[aria-label='Key metrics'] > article:nth-child(4) .cc-fill {
  animation-delay: 0.42s;
}

/* === 4. Analytics Row Entrance === */
section[aria-label='Analytics overview'] > article {
  opacity: 0;
  animation: ccFadeUp 0.55s cubic-bezier(0.22, 1, 0.36, 1) forwards;
  transition:
    transform 220ms ease,
    box-shadow 220ms ease,
    border-color 220ms ease;
}

section[aria-label='Analytics overview'] > article:nth-child(1) {
  animation-delay: 0.3s;
}
section[aria-label='Analytics overview'] > article:nth-child(2) {
  animation-delay: 0.38s;
}
section[aria-label='Analytics overview'] > article:nth-child(3) {
  animation-delay: 0.46s;
}

/* === 5. Status Breakdown Donut & Legend === */
.cc-donut {
  animation: ccDonutSpinIn 0.8s cubic-bezier(0.22, 1, 0.36, 1) 0.35s both;
  transition:
    transform 260ms cubic-bezier(0.22, 1, 0.36, 1),
    filter 260ms ease;
}

.cc-donut:hover {
  transform: scale(1.06) rotate(4deg);
  filter: saturate(1.12);
}

section[aria-label='Analytics overview'] ul li {
  padding: 0.2rem 0.4rem;
  border-radius: 8px;
  transition:
    transform 160ms ease,
    background-color 160ms ease;
}

section[aria-label='Analytics overview'] ul li:hover {
  transform: translateX(4px);
  background: color-mix(in srgb, var(--cc-accent) 8%, transparent);
}

/* === 6. Issues by Category Rows === */
section[aria-label='Analytics overview'] article:nth-child(2) .cursor-pointer {
  padding: 0.25rem 0.35rem;
  margin-inline: -0.35rem;
  border-radius: 10px;
  transition:
    background-color 160ms ease,
    transform 160ms ease;
}

section[aria-label='Analytics overview'] article:nth-child(2) .cursor-pointer:hover {
  background: color-mix(in srgb, var(--cc-accent) 6%, transparent);
  transform: translateX(2px);
}

section[aria-label='Analytics overview'] article:nth-child(2) .cursor-pointer:hover .cc-fill {
  filter: brightness(1.12);
}

/* Respect reduced-motion preference */
@media (prefers-reduced-motion: reduce) {
  .cc-fill,
  .cc-donut,
  section[aria-label='Key metrics'] > article,
  section[aria-label='Analytics overview'] > article,
  section[aria-label='Key metrics'] .cc-moss {
    animation: none !important;
    opacity: 1 !important;
    transform: none !important;
  }
}
/* === Header Bar Animations === */
header.cc-glass {
  opacity: 0;
  animation: ccFadeUp 0.45s cubic-bezier(0.22, 1, 0.36, 1) forwards;
}

.cc-search {
  transition:
    border-color 180ms ease,
    box-shadow 180ms ease,
    transform 180ms ease;
}

.cc-search:focus-within {
  border-color: var(--cc-accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--cc-accent) 18%, transparent);
  transform: translateY(-1px);
}

.cc-mode-pill {
  transition:
    transform 160ms ease,
    box-shadow 160ms ease,
    border-color 160ms ease;
}

.cc-mode-pill:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 16px rgba(30, 37, 36, 0.12);
}

.cc-mode-knob {
  transform: translateX(0);
  transition:
    transform 240ms cubic-bezier(0.22, 1, 0.36, 1),
    background-color 200ms ease;
}

.cc-mode-knob.is-dark {
  transform: translateX(6px);
}

.cc-cta {
  transition:
    transform 180ms ease,
    box-shadow 180ms ease,
    filter 180ms ease !important;
}

.cc-cta:hover {
  transform: translateY(-2px);
  filter: brightness(1.06);
  box-shadow: 0 12px 26px color-mix(in srgb, var(--cc-accent) 52%, transparent) !important;
}

.cc-cta:active {
  transform: translateY(0) scale(0.98);
}

/* === Spotlight Card ("Inspect Issue ->") === */
section[aria-label='Analytics overview'] > article:nth-child(3) .cc-danger {
  display: inline-block;
  animation: ccLivePulse 2.2s ease-in-out infinite;
}

.cc-inspect {
  transition:
    transform 180ms ease,
    box-shadow 180ms ease,
    filter 180ms ease;
}

.cc-inspect:hover {
  transform: translateY(-2px);
  filter: brightness(1.07);
  box-shadow: 0 12px 24px color-mix(in srgb, var(--cc-accent) 46%, transparent);
}

.cc-inspect:active {
  transform: translateY(0) scale(0.98);
}

/* === Recent Reports Table & Filter Pills === */
section[aria-label='Recent reports'] {
  opacity: 0;
  animation: ccFadeUp 0.55s cubic-bezier(0.22, 1, 0.36, 1) 0.42s forwards;
}

.cc-filter-pill {
  transition:
    background-color 180ms ease,
    color 180ms ease,
    transform 150ms ease,
    box-shadow 180ms ease;
}

.cc-filter-pill:hover {
  transform: translateY(-1px);
  background: color-mix(in srgb, var(--cc-accent) 10%, transparent);
  color: var(--cc-ink);
}

.cc-filter-pill.is-active {
  box-shadow: 0 6px 16px color-mix(in srgb, var(--cc-accent) 32%, transparent);
}

section[aria-label='Recent reports'] tbody tr {
  opacity: 0;
  animation: ccFadeUp 0.4s cubic-bezier(0.22, 1, 0.36, 1) forwards;
  transition:
    background-color 180ms ease,
    transform 180ms ease;
}

section[aria-label='Recent reports'] tbody tr:nth-child(1) {
  animation-delay: 0.48s;
}
section[aria-label='Recent reports'] tbody tr:nth-child(2) {
  animation-delay: 0.54s;
}
section[aria-label='Recent reports'] tbody tr:nth-child(3) {
  animation-delay: 0.6s;
}
section[aria-label='Recent reports'] tbody tr:nth-child(4) {
  animation-delay: 0.66s;
}
section[aria-label='Recent reports'] tbody tr:nth-child(n + 5) {
  animation-delay: 0.7s;
}

section[aria-label='Recent reports'] tbody tr:hover {
  background: color-mix(in srgb, var(--cc-accent) 6%, transparent);
  transform: translateX(3px);
}

@media (prefers-reduced-motion: reduce) {
  header.cc-glass,
  section[aria-label='Recent reports'],
  section[aria-label='Recent reports'] tbody tr,
  section[aria-label='Analytics overview'] > article:nth-child(3) .cc-danger {
    animation: none !important;
    opacity: 1 !important;
    transform: none !important;
  }
}
</style>
