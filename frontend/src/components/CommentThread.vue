<script setup>
import { nextTick, ref } from 'vue'
import { useSessionStore } from '../stores/session'
import CommentForm from './CommentForm.vue'
import CommentItem from './CommentItem.vue'

const props = defineProps({
  threads: { type: Array, required: true },
  /** Internal notes are for staff and administrators. The API hides them from students. */
  internal: { type: Boolean, default: false },
  post: { type: Function, required: true },
})
const userId = useSessionStore().user?.id
const list = ref(null)
const replyForm = ref(null)
const replyingTo = ref(null)
const copy = props.internal
  ? { empty: 'No internal notes yet.', label: 'Add internal note', action: 'Save internal note' }
  : { empty: 'No comments yet.', label: 'Add a comment', action: 'Post comment' }

const replyLabel = ({ root }) => {
  const own = props.internal ? 'Reply to your note' : 'Reply to your comment'
  return root.user_id === userId ? own : `Reply to ${root.author.name}`
}

async function openReply(id) {
  replyingTo.value = id
  await nextTick()
  replyForm.value?.[0]?.focus()
}

async function closeReply(id) {
  replyingTo.value = null
  await nextTick()
  list.value?.querySelector(`[data-reply="${id}"]`)?.focus()
}

async function send(body, parentId = null) {
  const comment = await props.post({ body, internal: props.internal, parentId })
  if (parentId) replyingTo.value = null
  // Move to the new comment. This scrolls it into view and reads it to screen reader users.
  await nextTick()
  list.value?.querySelector(`#comment-${comment.id}`)?.focus()
}
</script>

<template>
  <p v-if="!threads.length" class="mt-4 text-sm text-muted">{{ copy.empty }}</p>
  <ol v-else ref="list" class="mt-4 divide-y divide-edge border-t border-edge">
    <li v-for="thread in threads" :key="thread.root.id" class="py-4">
      <CommentItem :comment="thread.root" />
      <ol v-if="thread.replies.length" class="mt-4 space-y-4 pl-5">
        <li v-for="reply in thread.replies" :key="reply.id"><CommentItem :comment="reply" /></li>
      </ol>
      <CommentForm
        v-if="replyingTo === thread.root.id"
        ref="replyForm"
        class="mt-4"
        :label="replyLabel(thread)"
        action="Post reply"
        :outline="internal"
        cancellable
        :send="(body) => send(body, thread.root.id)"
        @cancel="closeReply(thread.root.id)"
      />
      <button
        v-else
        type="button"
        class="text-link mt-1 min-h-11 text-sm"
        :data-reply="thread.root.id"
        :aria-label="replyLabel(thread)"
        @click="openReply(thread.root.id)"
      >
        Reply
      </button>
    </li>
  </ol>
  <CommentForm
    class="border-t border-edge pt-4"
    :class="{ 'mt-4': !threads.length }"
    :label="copy.label"
    :action="copy.action"
    :outline="internal"
    :send="(body) => send(body)"
  />
</template>
