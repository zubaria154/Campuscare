<script setup>
const steps = ['Report a facility issue', 'Follow status updates', 'Rate the resolution']
</script>

<template>
  <div class="grid items-start gap-8 lg:grid-cols-2 lg:gap-12">
    <section class="lg:pt-10">
      <p class="text-xs font-semibold text-muted uppercase">Campus service desk</p>
      <h1 class="mt-3 text-3xl font-bold tracking-tight sm:text-4xl">
        Report campus issues and track repairs
      </h1>
      <p class="mt-4 text-muted">
        Report a facility issue, follow its progress, and hear back when it’s fixed.
      </p>
      <ol class="panel mt-5 hidden space-y-4 text-sm sm:block">
        <li v-for="(step, index) in steps" :key="step" class="flex justify-between gap-4">
          <span class="text-muted tabular-nums">0{{ index + 1 }}</span>
          <span class="font-semibold">{{ step }}</span>
        </li>
      </ol>
    </section>
    <section class="panel"><slot /></section>
  </div>
</template>
