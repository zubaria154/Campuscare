<script setup>
import { nextTick, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import FormAlert from '../components/FormAlert.vue'
import FormField from '../components/FormField.vue'
import PageHeader from '../components/PageHeader.vue'
import PhotoPicker from '../components/PhotoPicker.vue'
import { useCategoryStore } from '../stores/categories'
import { useReportDraftStore } from '../stores/reportDraft'
import { useSessionStore } from '../stores/session'
import { PRIORITIES } from '../utils/issues'
import { limitOf, toFormData, validateReport } from '../utils/reportForm'

const router = useRouter()
const categories = useCategoryStore()
const draft = useReportDraftStore()
draft.claim(useSessionStore().user.id)
const { form } = draft

const errors = ref({})
const message = ref('')
const categoryError = ref('')
const busy = ref(false)
const preparing = ref(false)
const formElement = ref(null)

async function loadCategories() {
  categoryError.value = ''
  try {
    await categories.load()
  } catch (error) {
    categoryError.value = readError(error).message
  }
}
loadCategories()

function clearError(field) {
  delete errors.value[field]
}

async function focusFirstError() {
  await nextTick()
  formElement.value?.querySelector('[aria-invalid=true]')?.focus()
}

async function submit() {
  if (busy.value || preparing.value) return
  message.value = ''
  errors.value = validateReport(form)
  if (Object.keys(errors.value).length) return focusFirstError()

  busy.value = true
  try {
    const { data } = await api.post('/issues', toFormData(form, draft.photo))
    draft.reset()
    await router.replace({
      name: 'report',
      params: { id: data.id },
      state: { submitted: data.id },
    })
  } catch (error) {
    // The session store sends the student to sign in. The draft stays for afterwards.
    if (error.response?.status === 401) return
    const result = readError(error)
    errors.value = result.fields
    if (!error.response) {
      message.value =
        'We could not confirm that your report was sent. Check My reports before you try again.'
    } else if (!Object.keys(result.fields).length) message.value = result.message
    busy.value = false
    await focusFirstError()
  } finally {
    busy.value = false
  }
}

function cancel() {
  draft.reset()
  router.push({ name: 'reports' })
}
</script>

<template>
  <PageHeader
    trail="Student / New report"
    title="Report an issue"
    subtitle="Tell the maintenance team what needs attention."
  />
  <div class="grid items-start gap-5 lg:grid-cols-[5fr_2fr]">
    <form ref="formElement" class="panel space-y-4" novalidate @submit.prevent="submit">
      <FormField v-slot="{ control }" label="Issue title" :error="errors.title">
        <input
          v-model="form.title"
          v-bind="control"
          class="control"
          :maxlength="limitOf('title')"
          required
          @input="clearError('title')"
        />
      </FormField>
      <FormField v-slot="{ control }" label="Description" :error="errors.description">
        <textarea
          v-model="form.description"
          v-bind="control"
          class="control"
          rows="4"
          :maxlength="limitOf('description')"
          required
          @input="clearError('description')"
        ></textarea>
      </FormField>
      <div class="grid gap-4 sm:grid-cols-2">
        <FormField v-slot="{ control }" label="Category" :error="errors.category_id">
          <select
            v-model="form.category_id"
            v-bind="control"
            class="control"
            required
            @change="
              (clearError('category_id'), draft.applyCategory(categories.find(form.category_id)))
            "
          >
            <option value="" disabled>Choose a category</option>
            <option v-for="item in categories.items" :key="item.id" :value="item.id">
              {{ item.name }}
            </option>
          </select>
        </FormField>
        <FormField v-slot="{ control }" label="Priority" :error="errors.priority">
          <select
            v-model="form.priority"
            v-bind="control"
            class="control"
            @change="draft.priorityChosen = true"
          >
            <option v-for="[value, label] in PRIORITIES" :key="value" :value="value">
              {{ label }}
            </option>
          </select>
        </FormField>
      </div>
      <p v-if="categoryError" role="alert" class="text-sm font-medium text-danger">
        Categories could not be loaded. {{ categoryError }}
        <button type="button" class="min-h-11 px-2 underline" @click="loadCategories">
          Try again
        </button>
      </p>
      <div class="grid gap-4 sm:grid-cols-3">
        <FormField v-slot="{ control }" label="Building" :error="errors.location_building">
          <input
            v-model="form.location_building"
            v-bind="control"
            class="control"
            :maxlength="limitOf('location_building')"
            required
            @input="clearError('location_building')"
          />
        </FormField>
        <FormField v-slot="{ control }" label="Floor" :error="errors.location_floor">
          <input
            v-model="form.location_floor"
            v-bind="control"
            class="control"
            :maxlength="limitOf('location_floor')"
            required
            @input="clearError('location_floor')"
          />
        </FormField>
        <FormField v-slot="{ control }" label="Room or area" :error="errors.location_room">
          <input
            v-model="form.location_room"
            v-bind="control"
            class="control"
            :maxlength="limitOf('location_room')"
            required
            @input="clearError('location_room')"
          />
        </FormField>
      </div>
      <PhotoPicker
        :photo="draft.photo"
        :error="errors.photo"
        @change="draft.setPhoto"
        @error="errors.photo = $event"
        @busy="preparing = $event"
      />
      <FormAlert :message="message" />
      <div class="flex flex-wrap gap-3 pt-1">
        <BaseButton type="submit" :disabled="busy || preparing">{{
          busy ? 'Submitting…' : 'Submit report'
        }}</BaseButton>
        <BaseButton outline :disabled="busy" @click="cancel">Cancel</BaseButton>
      </div>
    </form>
    <aside class="space-y-4 text-sm" aria-label="Help with your report">
      <section class="rounded-lg bg-tint p-5">
        <h2 class="font-bold">What to include</h2>
        <p class="mt-2 text-muted">
          Give the exact location, when the problem started, and what you saw. A photo is helpful
          but not required.
        </p>
      </section>
      <section class="rounded-lg bg-tint p-5">
        <h2 class="font-bold">After you submit</h2>
        <p class="mt-2 text-muted">
          Your report starts as Submitted. Follow its progress in My reports.
        </p>
      </section>
    </aside>
  </div>
</template>
