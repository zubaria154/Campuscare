<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import PageHeader from '../components/PageHeader.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useInboxChange } from '../composables/useInboxChange'
import { useSessionStore } from '../stores/session'
import { issueCode, priorityLabel } from '../utils/issues'

// Read once. The page stays on screen for a moment after signing out clears the user.
const { role } = useSessionStore().user
const route = useRoute()
const headings = {
  student: ['Student / Reports', 'My reports', 'Track the issues you’ve reported.'],
  staff: ['Staff / Issues', 'Assigned issues', 'Repairs assigned to you.'],
  admin: ['Admin / Issues', 'All issues', 'Every report across campus.'],
}
const heading = headings[role]
const result = ref(null)
const message = ref('')
const busy = ref(false)
const page = computed(() => Math.max(1, Number.parseInt(route.query.page, 10) || 1))
let latest = 0

async function load({ quiet = false } = {}) {
  const turn = ++latest
  busy.value = true
  if (!quiet) message.value = ''
  try {
    const { data } = await api.get('/issues', { params: { page: page.value } })
    if (turn === latest) result.value = data
  } catch (error) {
    if (turn === latest && !quiet) message.value = readError(error).message
  } finally {
    if (turn === latest) busy.value = false
  }
}
watch(page, () => load(), { immediate: true })
// A new notification means that a report changed.
useInboxChange(() => load({ quiet: true }))

const pageLink = (number) => ({ name: 'reports', query: number > 1 ? { page: number } : {} })
const detailLink = (issue) => ({ name: 'report', params: { id: issue.id } })
</script>

<template>
  <PageHeader :trail="heading[0]" :title="heading[1]" :subtitle="heading[2]">
    <BaseButton v-if="role === 'student'" class="w-full sm:w-auto" :to="{ name: 'report-new' }"
      >Report an issue</BaseButton
    >
  </PageHeader>

  <div v-if="message" class="panel" role="alert">
    <p class="font-medium text-danger">{{ message }}</p>
    <BaseButton class="mt-4" outline @click="load()">Try again</BaseButton>
  </div>
  <p v-else-if="!result" role="status" class="text-muted">Loading reports…</p>
  <div v-else-if="!result.data.length" class="panel">
    <h2 class="text-lg font-bold">
      {{ result.meta.total ? 'Nothing on this page' : 'No reports yet' }}
    </h2>
    <p class="mt-1 text-muted">
      <RouterLink v-if="result.meta.total" class="text-link" :to="pageLink(1)"
        >Go to the first page</RouterLink
      >
      <template v-else>{{
        role === 'staff'
          ? 'Repairs appear here when an administrator assigns them to you.'
          : 'Submitted reports appear here with their latest status.'
      }}</template>
    </p>
  </div>
  <section v-else :aria-busy="busy" aria-label="Reports">
    <table class="hidden w-full overflow-hidden rounded-lg bg-white text-sm md:table">
      <thead>
        <tr class="border border-edge text-left text-xs text-muted">
          <th scope="col" class="px-5 py-3 font-semibold">Issue</th>
          <th scope="col" class="px-3 py-3 font-semibold">Title</th>
          <th scope="col" class="px-3 py-3 font-semibold">Category</th>
          <th scope="col" class="px-3 py-3 font-semibold">Priority</th>
          <th scope="col" class="px-5 py-3 font-semibold">Status</th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="issue in result.data" :key="issue.id" class="border border-edge">
          <td class="px-5 py-3 font-semibold whitespace-nowrap tabular-nums">
            {{ issueCode(issue.id) }}
          </td>
          <td class="px-3 py-3 wrap-anywhere">
            <RouterLink class="text-link" :to="detailLink(issue)">{{ issue.title }}</RouterLink>
          </td>
          <td class="px-3 py-3">{{ issue.category }}</td>
          <td class="px-3 py-3">{{ priorityLabel(issue.priority) }}</td>
          <td class="px-5 py-3"><StatusBadge :status="issue.status" /></td>
        </tr>
      </tbody>
    </table>
    <ul class="space-y-3 md:hidden">
      <li v-for="issue in result.data" :key="issue.id" class="panel">
        <p class="text-sm text-muted">{{ issueCode(issue.id) }} · {{ issue.category }}</p>
        <RouterLink
          class="my-1 flex min-h-11 items-center font-semibold underline underline-offset-4 wrap-anywhere"
          :to="detailLink(issue)"
          >{{ issue.title }}</RouterLink
        >
        <p class="flex flex-wrap items-center gap-3 text-sm text-muted">
          <StatusBadge class="text-ink" :status="issue.status" />
          {{ priorityLabel(issue.priority) }} priority
        </p>
      </li>
    </ul>
    <nav
      aria-label="Report pages"
      class="mt-4 flex flex-wrap items-center justify-between gap-3 text-sm text-muted"
    >
      <span
        >Showing {{ result.meta.from }}–{{ result.meta.to }} of
        {{ result.meta.total }} reports</span
      >
      <span class="flex items-center gap-3">
        <RouterLink
          v-if="page > 1"
          class="text-link inline-flex min-h-11 items-center"
          :to="pageLink(page - 1)"
          >Previous</RouterLink
        >
        <span class="font-semibold text-ink"
          >Page {{ result.meta.current_page }} of {{ result.meta.last_page }}</span
        >
        <RouterLink
          v-if="page < result.meta.last_page"
          class="text-link inline-flex min-h-11 items-center"
          :to="pageLink(page + 1)"
          >Next</RouterLink
        >
      </span>
    </nav>
  </section>
</template>
