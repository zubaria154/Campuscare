<script setup>
import { nextTick, ref } from 'vue'
import { readError } from '../api/errors'
import { COMMENT_LIMIT } from '../utils/comments'
import BaseButton from './BaseButton.vue'
import FormAlert from './FormAlert.vue'
import FormField from './FormField.vue'

const props = defineProps({
  label: { type: String, required: true },
  action: { type: String, required: true },
  outline: { type: Boolean, default: false },
  cancellable: { type: Boolean, default: false },
  /** Sends the text. The form keeps it if this fails. */
  send: { type: Function, required: true },
})
const emit = defineEmits(['cancel'])
const body = ref('')
const fieldError = ref('')
const message = ref('')
const busy = ref(false)
const form = ref(null)

const focus = () => form.value?.querySelector('textarea').focus()
defineExpose({ focus })

async function submit() {
  if (busy.value) return
  message.value = ''
  fieldError.value = body.value.trim() ? '' : 'Write something first.'
  if (fieldError.value) return focus()

  busy.value = true
  try {
    await props.send(body.value.trim())
    body.value = ''
  } catch (error) {
    const result = readError(error)
    fieldError.value = result.fields.body ?? ''
    if (!error.response) {
      message.value =
        'We could not confirm that this was sent. Reload the page to check before you try again.'
    } else if (!fieldError.value) message.value = result.message
    if (fieldError.value) {
      await nextTick()
      focus()
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form ref="form" class="space-y-3" novalidate @submit.prevent="submit">
    <FormField v-slot="{ control }" :label="label" :error="fieldError">
      <textarea
        v-model="body"
        v-bind="control"
        class="control"
        rows="3"
        :maxlength="COMMENT_LIMIT"
        :readonly="busy"
        required
        @input="fieldError = ''"
      ></textarea>
    </FormField>
    <FormAlert :message="message" />
    <div class="flex flex-wrap gap-3">
      <BaseButton type="submit" :outline="outline" :disabled="busy">{{
        busy ? 'Sending…' : action
      }}</BaseButton>
      <BaseButton v-if="cancellable" outline :disabled="busy" @click="emit('cancel')"
        >Cancel</BaseButton
      >
    </div>
  </form>
</template>
