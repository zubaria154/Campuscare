<script setup>
import { nextTick, ref, watch } from 'vue'

const props = defineProps({ message: { type: String, default: '' } })
const box = ref(null)
// Bring the message into view. On a phone it may otherwise appear off-screen.
watch(
  () => props.message,
  async (message) => {
    if (!message) return
    await nextTick()
    box.value?.focus()
  },
)
</script>

<template>
  <div
    v-if="message"
    ref="box"
    role="alert"
    tabindex="-1"
    class="rounded-md border border-danger bg-danger-tint px-4 py-3 text-sm font-medium text-danger"
  >
    {{ message }}
    <slot />
  </div>
</template>
