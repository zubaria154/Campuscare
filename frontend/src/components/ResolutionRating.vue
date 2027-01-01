<script setup>
import { nextTick, ref, useId } from 'vue'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from './BaseButton.vue'
import FormAlert from './FormAlert.vue'
import FormField from './FormField.vue'

const props = defineProps({
  issueId: { type: Number, required: true },
  /** The saved rating, or null if the reporter can still give one. */
  review: { type: Object, default: null },
})
const emit = defineEmits(['rated', 'stale'])
const id = useId()
const rating = ref(null)
const comment = ref('')
const errors = ref({})
const message = ref('')
const busy = ref(false)
const form = ref(null)
const result = ref(null)

async function submit() {
  if (busy.value) return
  message.value = ''
  errors.value = rating.value ? {} : { rating: 'Choose a rating from 1 to 5.' }
  if (errors.value.rating) return form.value.querySelector('input').focus()

  busy.value = true
  try {
    const { data } = await api.post(`/issues/${props.issueId}/feedback`, {
      rating: rating.value,
      comment: comment.value.trim() || null,
    })
    emit('rated', data.data)
    await nextTick()
    result.value?.focus()
  } catch (error) {
    const problem = readError(error)
    errors.value = problem.fields
    if (!error.response) {
      message.value =
        'We could not confirm that your rating was sent. Reload the page to check before you try again.'
    } else if (error.response.status === 409) {
      // Rated in another tab, or the report changed. Show its latest state.
      message.value = error.response.data?.message ?? problem.message
      emit('stale')
    } else if (!Object.keys(problem.fields).length) message.value = problem.message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <section class="panel">
    <div v-if="review" ref="result" tabindex="-1" class="outline-none">
      <h2 class="text-lg font-bold">Resolution feedback</h2>
      <p class="mt-2 font-semibold">{{ review.rating }} out of 5</p>
      <p v-if="review.comment" class="mt-1 max-w-prose whitespace-pre-line wrap-anywhere">
        {{ review.comment }}
      </p>
    </div>
    <form v-else ref="form" class="space-y-4" novalidate @submit.prevent="submit">
      <h2 class="text-lg font-bold">Rate the resolution</h2>
      <fieldset :aria-describedby="errors.rating ? `${id}-error` : undefined">
        <legend class="text-sm text-muted">Choose a rating from 1 (poor) to 5 (excellent).</legend>
        <div class="mt-2 flex flex-wrap gap-3">
          <label
            v-for="value in 5"
            :key="value"
            class="grid size-11 cursor-pointer place-items-center rounded-md border-2 border-action font-semibold hover:bg-tint has-checked:bg-action has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-[#4c6fbf]"
          >
            <input
              v-model="rating"
              type="radio"
              class="sr-only"
              :name="`${id}-rating`"
              :value="value"
              @change="errors.rating = ''"
            />
            {{ value }}
          </label>
        </div>
        <p v-if="rating" class="mt-2 text-sm font-semibold">Selected: {{ rating }} out of 5</p>
        <p
          v-if="errors.rating"
          :id="`${id}-error`"
          role="alert"
          class="mt-2 text-sm font-medium text-danger"
        >
          {{ errors.rating }}
        </p>
      </fieldset>
      <FormField
        v-slot="{ control }"
        label="Comment (optional)"
        hint="You can rate each report once."
        :error="errors.comment"
      >
        <textarea
          v-model="comment"
          v-bind="control"
          class="control"
          rows="3"
          maxlength="1000"
        ></textarea>
      </FormField>
      <FormAlert :message="message" />
      <BaseButton type="submit" :disabled="busy">{{
        busy ? 'Sending…' : 'Submit feedback'
      }}</BaseButton>
    </form>
  </section>
</template>
