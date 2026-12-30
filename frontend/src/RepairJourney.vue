<script setup>
import { computed } from 'vue'
const props = defineProps({ issue: { type: Object, required: true }, student: Boolean })
const steps = [
  ['submitted', 'Submitted', 'Your report is waiting for review.'],
  [
    'acknowledged',
    'Acknowledged',
    'The maintenance team has reviewed your report. A technician will be assigned next.',
  ],
  ['assigned', 'Assigned', 'A technician has been assigned to your report.'],
  [
    'in_progress',
    'In progress',
    'Work has started. Use the conversation below to share any access details.',
  ],
  ['resolved', 'Resolved', 'The technician has marked the work as complete.'],
  ['closed', 'Closed', 'The maintenance team has closed this report.'],
]
const index = computed(() => steps.findIndex(([key]) => key === props.issue.status))
</script>
<template>
  <section v-if="index >= 0" class="journey" aria-label="Repair status">
    <div class="d-flex justify-content-between flex-wrap gap-2" role="status" aria-atomic="true">
      <strong>{{ steps[index][1] }}</strong>
      <span>Step {{ index + 1 }} of {{ steps.length }}</span>
    </div>
    <div class="journey__steps" aria-hidden="true">
      <span v-for="([key], n) in steps" :key="key" :class="{ 'step--done': n <= index }"></span>
    </div>
    <p v-if="student" class="mb-0">
      {{ steps[index][2] }}
      <template v-if="index >= 4">{{
        issue.review ? 'Thank you for your feedback.' : 'You can now rate the repair below.'
      }}</template>
    </p>
  </section>
</template>
<style scoped>
.journey {
  background: #f4f4f6;
  padding: 1rem;
  border-radius: 3px;
  margin: 1rem 0;
  color: #141419;
}
.journey__steps {
  display: grid;
  grid-template-columns: repeat(6, 1fr);
  gap: 5px;
  margin: 0.7rem 0;
}
.journey__steps span {
  border-radius: 5px;
  height: 7px;
  background: #cccdd0;
}
.journey__steps .step--done {
  background: #ce0010;
}
</style>
