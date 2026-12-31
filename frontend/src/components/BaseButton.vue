<script setup>
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

const props = defineProps({
  to: { type: [String, Object], default: null },
  type: { type: String, default: 'button' },
  outline: { type: Boolean, default: false },
})
const look = computed(() =>
  props.outline
    ? 'border-action bg-white text-action hover:bg-tint'
    : 'border-action bg-action text-white hover:border-ink hover:bg-ink',
)
</script>

<template>
  <component
    :is="to ? RouterLink : 'button'"
    :to="to ?? undefined"
    :type="to ? undefined : type"
    :class="look"
    class="inline-flex min-h-11 items-center justify-center rounded-md border-2 px-5 py-2 text-center font-semibold disabled:cursor-not-allowed disabled:border-line disabled:bg-tint disabled:text-muted"
  >
    <slot />
  </component>
</template>
