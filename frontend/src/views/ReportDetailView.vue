<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import CommentThread from '../components/CommentThread.vue'
import IssuePhoto from '../components/IssuePhoto.vue'
import PageHeader from '../components/PageHeader.vue'
import ResolutionRating from '../components/ResolutionRating.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useComments } from '../composables/useComments'
import { useInboxChange } from '../composables/useInboxChange'
import { useCategoryStore } from '../stores/categories'
import { useSessionStore } from '../stores/session'
import { buildTimeline, formatTime, issueCode, placeOf, priorityLabel } from '../utils/issues'

const id = Number(useRoute().params.id)
// Read once. The page stays on screen for a moment after signing out clears the user.
const { role } = useSessionStore().user
const categories = useCategoryStore()
const { loaded, loadError, publicThreads, internalThreads, ...comments } = useComments(id)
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
    comments.load()
  } catch (error) {
    message.value = readError(error).message
  }
}
load()

/** Updates the page in the background, without clearing what someone is typing. */
async function refresh() {
  if (!issue.value) return
  try {
    const { data } = await api.get(`/issues/${id}`)
    // Photos never change, but each reply signs new links. Keep the old ones to avoid a reload.
    issue.value = { ...data, attachments: issue.value.attachments }
    comments.load({ quiet: true })
  } catch {
    // Keep showing the last version. The next change tries again.
  }
}
useInboxChange(refresh, id)

// Null means the report has no rating yet. Without the ratings API the field is missing.
const canRate = computed(
  () =>
    role === 'student' &&
    issue.value.review === null &&
    ['resolved', 'closed'].includes(issue.value.status),
)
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
    <!-- On a phone the comments come last, below the timeline. -->
    <div class="grid items-start gap-5 lg:grid-cols-[2fr_1fr] lg:grid-rows-[auto_1fr]">
      <div class="space-y-5">
        <section class="panel" aria-label="Details">
          <p class="flex flex-wrap items-center gap-3 text-sm text-muted">
            <StatusBadge class="text-ink" :status="issue.status" />{{ summary }}
          </p>
          <p class="mt-4 max-w-prose whitespace-pre-line wrap-anywhere">{{ issue.description }}</p>
          <div v-if="issue.attachments?.length" class="mt-5 space-y-3">
            <IssuePhoto v-for="file in issue.attachments" :key="file.id" :url="file.url" />
          </div>
        </section>
        <ResolutionRating
          v-if="issue.review || canRate"
          :issue-id="id"
          :review="issue.review"
          @rated="issue.review = $event"
          @stale="refresh"
        />
      </div>
      <div class="space-y-5 lg:col-start-2 lg:row-span-2 lg:row-start-1">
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
        <section v-if="role !== 'student' && loaded" class="panel">
          <h2 class="text-lg font-bold">Internal notes</h2>
          <p class="mt-1 text-sm text-muted">
            Visible only to maintenance staff and administrators.
          </p>
          <CommentThread internal :threads="internalThreads" :post="comments.post" />
        </section>
      </div>
      <section class="panel">
        <h2 class="text-lg font-bold">Comments</h2>
        <p class="mt-1 text-sm text-muted">Visible to the reporter and service team.</p>
        <div v-if="loadError" role="alert" class="mt-4">
          <p class="text-sm font-medium text-danger">
            Comments could not be loaded. {{ loadError }}
          </p>
          <BaseButton class="mt-3" outline @click="comments.load()">Try again</BaseButton>
        </div>
        <p v-else-if="!loaded" role="status" class="mt-4 text-sm text-muted">Loading comments…</p>
        <CommentThread v-else :threads="publicThreads" :post="comments.post" />
      </section>
    </div>
  </template>
</template>
