<script setup>
import { nextTick, ref } from 'vue'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import BellIcon from '../components/BellIcon.vue'
import PageHeader from '../components/PageHeader.vue'
import { useNotificationStore } from '../stores/notifications'
import { useSessionStore } from '../stores/session'
import { formatTime, issueCode } from '../utils/issues'
import { notificationTitle } from '../utils/notifications'

// Read once. The page stays on screen for a moment after signing out clears the user.
const { role } = useSessionStore().user
const inbox = useNotificationStore()
const loadError = ref('')
const message = ref('')
const busy = ref(false)
const list = ref(null)

async function load() {
  loadError.value = ''
  try {
    await inbox.refresh()
  } catch (error) {
    loadError.value = readError(error).message
  }
}
load()

async function attempt(action) {
  message.value = ''
  try {
    await action()
  } catch (error) {
    message.value = readError(error).message
  }
}

// Opening the report matters more than the read mark, so this does not wait or show an error.
const open = (item) => inbox.markRead(item).catch(() => {})

async function markRead(item) {
  await attempt(() => inbox.markRead(item))
  // The button is gone once the item is read, so keep keyboard users in the same row.
  await nextTick()
  if (item.read_at) list.value?.querySelector(`[data-open="${item.id}"]`)?.focus()
}

async function loadMore() {
  busy.value = true
  await attempt(inbox.loadMore)
  busy.value = false
}
</script>

<template>
  <PageHeader
    :trail="`${role} / Live updates`"
    title="Notifications"
    :subtitle="
      role === 'student'
        ? 'Status changes and comments on your reports.'
        : 'Changes and comments on the issues you handle.'
    "
  />
  <div v-if="!inbox.loaded && loadError" class="panel" role="alert">
    <p class="font-medium text-danger">{{ loadError }}</p>
    <BaseButton class="mt-4" outline @click="load">Try again</BaseButton>
  </div>
  <p v-else-if="!inbox.loaded" role="status" class="text-muted">Loading notifications…</p>
  <div v-else-if="!inbox.items.length" class="panel">
    <h2 class="text-lg font-bold">No notifications yet</h2>
    <p class="mt-1 text-muted">Status changes and comments will appear here.</p>
  </div>
  <template v-else>
    <p role="status" class="mb-4 inline-block rounded bg-line px-2.5 py-1 text-sm">
      {{ inbox.unread }} unread
    </p>
    <p v-if="message" role="alert" class="mb-4 text-sm font-medium text-danger">{{ message }}</p>
    <ul ref="list" class="panel divide-y divide-edge !py-0">
      <li
        v-for="item in inbox.items"
        :key="item.id"
        class="flex flex-wrap items-center gap-x-4 gap-y-2 py-4"
      >
        <BellIcon :class="{ 'text-muted': item.read_at }" />
        <div class="min-w-40 flex-1">
          <h2 class="text-base" :class="item.read_at ? 'font-medium' : 'font-bold'">
            {{ notificationTitle(item) }}
          </h2>
          <p class="text-sm text-muted">
            {{ issueCode(item.data.issue_id) }} ·
            <time :datetime="item.created_at">{{ formatTime(item.created_at) }}</time>
          </p>
        </div>
        <div class="flex items-center gap-2 max-sm:w-full max-sm:pl-9">
          <span v-if="item.read_at" class="px-2 text-sm text-muted">Read</span>
          <button
            v-else
            type="button"
            class="text-link min-h-11 px-2 text-sm"
            :aria-label="`Mark as read: ${notificationTitle(item)}, ${issueCode(item.data.issue_id)}`"
            @click="markRead(item)"
          >
            Mark as read
          </button>
          <BaseButton
            outline
            :to="{ name: 'report', params: { id: item.data.issue_id } }"
            :data-open="item.id"
            :aria-label="`View issue ${issueCode(item.data.issue_id)}`"
            @click="open(item)"
            >View issue</BaseButton
          >
        </div>
      </li>
    </ul>
    <BaseButton v-if="inbox.hasMore" class="mt-4" outline :disabled="busy" @click="loadMore">{{
      busy ? 'Loading…' : 'Show older'
    }}</BaseButton>
  </template>
</template>
