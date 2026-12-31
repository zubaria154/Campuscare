<script setup>
import { nextTick, ref, useId } from 'vue'
import { preparePhoto } from '../utils/photo'
import BaseButton from './BaseButton.vue'

const props = defineProps({
  photo: { type: Object, default: null },
  error: { type: String, default: '' },
})
const emit = defineEmits(['change', 'error', 'busy'])
const id = useId()
const input = ref(null)
const addButton = ref(null)
const busy = ref(false)

async function select(event) {
  const [file] = event.target.files
  // Clear the input, so choosing the same file again still counts as a change.
  event.target.value = ''
  if (!file) return
  busy.value = true
  emit('busy', true)
  emit('error', '')
  try {
    emit('change', await preparePhoto(file), file.name)
  } catch (error) {
    // Any photo chosen earlier stays in place. The photo is optional, so this never blocks sending.
    emit('error', error.message)
  } finally {
    busy.value = false
    emit('busy', false)
  }
}

async function remove() {
  emit('change', null)
  emit('error', '')
  await nextTick()
  addButton.value?.$el.focus()
}
const size = () => `${Math.max(1, Math.round(props.photo.blob.size / 1024))} KB`
</script>

<template>
  <div role="group" :aria-labelledby="`${id}-label`">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <p :id="`${id}-label`" class="flex items-center gap-2 text-sm font-semibold">
        <svg
          class="size-6"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="1.75"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
        >
          <rect x="3" y="3" width="18" height="18" rx="2" />
          <circle cx="8.5" cy="8.5" r="1.5" />
          <path d="m21 15-5-5L5 21" />
        </svg>
        Photo (optional)
      </p>
      <BaseButton
        ref="addButton"
        outline
        :disabled="busy"
        :aria-describedby="error ? `${id}-error ${id}-hint` : `${id}-hint`"
        @click="input.click()"
        >{{ photo ? 'Change photo' : 'Add photo' }}</BaseButton
      >
      <input
        ref="input"
        type="file"
        accept="image/jpeg,image/png,image/webp"
        hidden
        data-testid="photo-input"
        @change="select"
      />
    </div>
    <p :id="`${id}-hint`" class="mt-1 text-sm text-muted">
      One JPEG, PNG or WebP photo. Large photos are made smaller before upload.
    </p>
    <p v-if="busy" role="status" class="mt-2 text-sm">Preparing photo…</p>
    <p v-if="error" :id="`${id}-error`" role="alert" class="mt-2 text-sm font-medium text-danger">
      {{ error }}
    </p>
    <div
      v-if="photo"
      class="mt-3 flex flex-wrap items-center gap-4 rounded-md border border-edge bg-page p-3"
    >
      <img
        :src="photo.preview"
        alt="Preview of the selected photo"
        class="size-20 rounded object-cover"
      />
      <p class="min-w-0 flex-1 text-sm">
        <span class="block truncate" :title="photo.name">{{ photo.name }}</span><span
          class="block text-muted"
          >{{ size() }}</span
        >
      </p>
      <button
        type="button"
        class="text-link min-h-11 px-2 text-sm"
        :disabled="busy"
        @click="remove"
      >
        Remove photo
      </button>
    </div>
  </div>
</template>
