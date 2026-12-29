<script setup>
import { computed, useId } from 'vue'

const props = defineProps({
  label: { type: String, required: true },
  error: { type: String, default: '' },
  hint: { type: String, default: '' },
})
const id = useId()
// Spread these on the input, so its label, hint and error are announced together.
const control = computed(() => ({
  id,
  'aria-invalid': props.error ? 'true' : undefined,
  'aria-describedby':
    [props.error && `${id}-error`, props.hint && `${id}-hint`].filter(Boolean).join(' ') ||
    undefined,
}))
</script>

<template>
  <div>
    <label :for="id" class="mb-1.5 block text-sm font-semibold">{{ label }}</label>
    <slot :control="control" />
    <p v-if="error" :id="`${id}-error`" class="mt-1.5 text-sm font-medium text-danger">
      {{ error }}
    </p>
    <p v-if="hint" :id="`${id}-hint`" class="mt-1.5 text-sm text-muted">{{ hint }}</p>
  </div>
</template>
