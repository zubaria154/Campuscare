<script setup>
import { nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import FormAlert from '../components/FormAlert.vue'
import FormField from '../components/FormField.vue'
import GuestLayout from '../components/GuestLayout.vue'
import { useSessionStore } from '../stores/session'

const session = useSessionStore()
const router = useRouter()
const form = reactive({
  name: '',
  email: '',
  department_id: '',
  password: '',
  password_confirmation: '',
})
const departments = ref([])
const errors = ref({})
const message = ref('')
const busy = ref(false)
const formElement = ref(null)

onMounted(async () => {
  try {
    departments.value = (await api.get('/departments')).data
  } catch {
    // The department is optional, so students can still register without the list.
  }
})

async function submit() {
  if (busy.value) return
  errors.value = {}
  message.value = ''
  if (form.password !== form.password_confirmation) {
    errors.value = { password_confirmation: 'The passwords do not match.' }
  } else {
    busy.value = true
    try {
      await session.register({ ...form, department_id: form.department_id || null })
      await router.push({ name: 'sign-in', query: { registered: 1 } })
    } catch (error) {
      const result = readError(error)
      errors.value = result.fields
      if (!Object.keys(result.fields).length) message.value = result.message
    } finally {
      busy.value = false
    }
  }
  await nextTick()
  formElement.value?.querySelector('[aria-invalid=true]')?.focus()
}
</script>

<template>
  <GuestLayout>
    <h2 class="text-xl font-bold">Create an account</h2>
    <p class="mt-2 text-sm text-muted">Student and campus resident registration</p>
    <form ref="formElement" class="mt-4 space-y-4" @submit.prevent="submit">
      <FormField v-slot="{ control }" label="Full name" :error="errors.name">
        <input
          v-model.trim="form.name"
          v-bind="control"
          class="control"
          autocomplete="name"
          maxlength="255"
          required
        />
      </FormField>
      <FormField v-slot="{ control }" label="Campus email" :error="errors.email">
        <input
          v-model.trim="form.email"
          v-bind="control"
          class="control"
          type="email"
          autocomplete="username"
          maxlength="255"
          required
        />
      </FormField>
      <FormField v-slot="{ control }" label="Department (optional)" :error="errors.department_id">
        <select v-model="form.department_id" v-bind="control" class="control">
          <option value="">Select department</option>
          <option v-for="item in departments" :key="item.id" :value="item.id">
            {{ item.name }}
          </option>
        </select>
      </FormField>
      <FormField
        v-slot="{ control }"
        label="Password"
        hint="Use at least 8 characters."
        :error="errors.password"
      >
        <input
          v-model="form.password"
          v-bind="control"
          class="control"
          type="password"
          autocomplete="new-password"
          minlength="8"
          maxlength="72"
          required
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        label="Confirm password"
        :error="errors.password_confirmation"
      >
        <input
          v-model="form.password_confirmation"
          v-bind="control"
          class="control"
          type="password"
          autocomplete="new-password"
          maxlength="72"
          required
        />
      </FormField>
      <FormAlert :message="message" />
      <BaseButton type="submit" :disabled="busy">{{
        busy ? 'Creating account…' : 'Create account'
      }}</BaseButton>
    </form>
    <p class="mt-5 text-sm">
      Already registered?
      <RouterLink class="text-link" :to="{ name: 'sign-in' }">Sign in</RouterLink>
    </p>
  </GuestLayout>
</template>
