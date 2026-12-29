<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { api } from '../api/client'

const props = defineProps({ url: { type: String, required: true } })
const source = ref('')
const failed = ref(false)
let gone = false

function release() {
  if (source.value) URL.revokeObjectURL(source.value)
  source.value = ''
}

// The signed link also needs the bearer token, which an <img> cannot send. Fetch the file instead.
watch(
  () => props.url,
  async (url) => {
    release()
    failed.value = false
    try {
      const { data } = await api.get(url, { baseURL: '', responseType: 'blob' })
      if (!gone && url === props.url) source.value = URL.createObjectURL(data)
    } catch {
      failed.value = true
    }
  },
  { immediate: true },
)
onBeforeUnmount(() => {
  gone = true
  release()
})
</script>

<template>
  <p v-if="failed" role="status" class="text-sm text-muted">
    The photo could not be loaded. Reload the page to try again.
  </p>
  <p v-else-if="!source" role="status" class="text-sm text-muted">Loading photo…</p>
  <img v-else :src="source" alt="Photo attached to this report" class="max-h-96 rounded-md" />
</template>
