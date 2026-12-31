<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import IssuePhoto from '../components/IssuePhoto.vue'
import PageHeader from '../components/PageHeader.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useCategoryStore } from '../stores/categories'
import { useSessionStore } from '../stores/session'
import { buildTimeline, formatTime, issueCode, placeOf, priorityLabel } from '../utils/issues'

const id = Number(useRoute().params.id)
// Read once. The page stays on screen for a moment after signing out clears the user.
const { role } = useSessionStore().user
const categories = useCategoryStore()
const issue = ref(null)
const message = ref('')
const timeline = computed(() => buildTimeline(issue.value))
const justSubmitted = window.history.state?.submitted === id
const summary = computed(() =>
  [
    categories.find(issue.value.category_id)?.name,
    `${priorityLabel(issue.value.priority)} priority`,
  ]
    .filter(Boolean)
    .join(' · '),
)

async function load() {
  message.value = ''
  // The category name is a detail. The report still opens without it.
  categories.load().catch(() => {})
  try {
    issue.value = (await api.get(`/issues/${id}`)).data
  } catch (error) {
    message.value = readError(error).message
  }
}
load()
</script>

<template>
  <div v-if="message" class="panel" role="alert">
    <h1 class="text-xl font-bold">Report unavailable</h1>
    <p class="mt-1 text-muted">{{ message }}</p>
    <div class="mt-4 flex flex-wrap gap-3">
      <BaseButton @click="load">Try again</BaseButton>
      <BaseButton outline :to="{ name: 'reports' }">Back to reports</BaseButton>
    </div>
  </div>
  <p v-else-if="!issue" role="status" class="text-muted">Loading report…</p>
  <template v-else>
    <p
      v-if="justSubmitted"
      role="status"
      class="mb-5 rounded-md border border-line bg-tint px-4 py-3 font-medium"
    >
      Report submitted. Its reference is
      <span class="whitespace-nowrap">{{ issueCode(issue.id) }}.</span>
    </p>
    <PageHeader
      :trail="`${role} / ${issueCode(issue.id)}`"
      :title="issue.title"
      :subtitle="placeOf(issue)"
    />
    <div class="grid items-start gap-5 lg:grid-cols-[2fr_1fr]">
      <section class="panel" aria-label="Details">
        <p class="flex flex-wrap items-center gap-3 text-sm text-muted">
          <StatusBadge class="text-ink" :status="issue.status" />{{ summary }}
        </p>
        <p class="mt-4 max-w-prose whitespace-pre-line wrap-anywhere">{{ issue.description }}</p>
        <div v-if="issue.attachments?.length" class="mt-5 space-y-3">
          <IssuePhoto v-for="file in issue.attachments" :key="file.id" :url="file.url" />
        </div>
      </section>
      <section class="panel">
        <h2 class="text-lg font-bold">Status timeline</h2>
        <ol class="mt-3 text-sm">
          <li
            v-for="step in timeline"
            :key="step.key"
            :aria-current="step.current ? 'step' : undefined"
            class="flex justify-between gap-4 border-t border-edge py-2.5"
          >
            <span :class="step.current ? 'font-semibold' : 'text-muted'">{{ step.label }}</span>
            <span class="text-right font-semibold">
              <span v-if="step.current" class="block">Current</span>
              <time v-if="step.at" :datetime="step.at">{{ formatTime(step.at) }}</time>
              <template v-else-if="!step.current">Pending</template>
            </span>
          </li>
        </ol>
      </section>
    </div>
  </template>
</template>
