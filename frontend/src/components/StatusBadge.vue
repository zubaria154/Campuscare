<script setup>
import { statusLabel } from '../utils/issues'

defineProps({ status: { type: String, required: true } })
</script>

<template>
  <span class="inline-block rounded bg-line px-2.5 py-1 text-sm whitespace-nowrap">{{
    statusLabel(status)
  }}</span>
</template>
