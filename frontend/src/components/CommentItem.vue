<script setup>
import { useSessionStore } from '../stores/session'
import { authorRole } from '../utils/comments'
import { formatTime } from '../utils/issues'

const props = defineProps({ comment: { type: Object, required: true } })
const mine = props.comment.user_id === useSessionStore().user?.id
</script>

<template>
  <article :id="`comment-${comment.id}`" tabindex="-1" class="rounded-sm outline-offset-4">
    <p class="text-sm wrap-anywhere">
      <span class="font-semibold">{{ comment.author.name }}{{ mine ? ' (you)' : '' }}</span>
      <span class="text-muted">
        · {{ authorRole(comment.author) }} ·
        <time :datetime="comment.created_at">{{ formatTime(comment.created_at) }}</time></span
      >
    </p>
    <p class="mt-1 max-w-prose whitespace-pre-line wrap-anywhere">{{ comment.body }}</p>
  </article>
</template>
