<script setup>
defineProps({
  trail: { type: String, default: '' },
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
})
</script>

<template>
  <div class="mb-6 flex flex-wrap items-end justify-between gap-4">
    <div class="min-w-0">
      <p v-if="trail" class="text-xs font-semibold text-muted uppercase">{{ trail }}</p>
      <h1 class="mt-1 text-3xl font-bold tracking-tight wrap-anywhere sm:text-4xl">{{ title }}</h1>
      <p v-if="subtitle" class="mt-2 text-muted">{{ subtitle }}</p>
    </div>
    <slot />
  </div>
</template>
