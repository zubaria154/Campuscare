<script setup>
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import FormAlert from '../components/FormAlert.vue'
import FormField from '../components/FormField.vue'
import GuestLayout from '../components/GuestLayout.vue'
import { safeRedirect } from '../router'
import { useSessionStore } from '../stores/session'

const session = useSessionStore()
const route = useRoute()
const router = useRouter()
const form = reactive({ email: '', password: '', remember: false })
const message = ref('')
const busy = ref(false)

async function submit() {
  if (busy.value) return
  busy.value = true
  message.value = ''
  try {
    await session.signIn(form)
    await router.replace(safeRedirect(route.query.redirect))
  } catch (error) {
    const status = error.response?.status
    if (status === 401) message.value = 'The email or password is incorrect.'
    else if (status === 403) {
      message.value = 'This account is not active. New accounts need administrator approval.'
    } else message.value = readError(error).message
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <GuestLayout>
    <h2 class="text-xl font-bold">Sign in</h2>
    <p class="mt-2 text-sm text-muted">Use your campus email to continue.</p>
    <p
      v-if="route.query.registered"
      role="status"
      class="mt-4 rounded-md bg-tint px-4 py-3 text-sm font-medium"
    >
      Account created. You can sign in once an administrator approves it.
    </p>
    <p
      v-else-if="route.query.expired"
      role="status"
      class="mt-4 rounded-md bg-tint px-4 py-3 text-sm font-medium"
    >
      Your session has ended. Sign in to continue where you left off.
    </p>
    <form class="mt-4 space-y-4" @submit.prevent="submit">
      <FormField v-slot="{ control }" label="Campus email">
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
      <FormField v-slot="{ control }" label="Password">
        <input
          v-model="form.password"
          v-bind="control"
          class="control"
          type="password"
          autocomplete="current-password"
          maxlength="72"
          required
        />
      </FormField>
      <label class="flex min-h-11 w-fit items-center gap-3 text-sm">
        <input v-model="form.remember" type="checkbox" class="size-5" />
        Remember me
      </label>
      <FormAlert :message="message" />
      <BaseButton type="submit" :disabled="busy">{{ busy ? 'Signing in…' : 'Sign in' }}</BaseButton>
    </form>
    <p class="mt-5 text-sm">
      New to CampusCare?
      <RouterLink class="text-link" :to="{ name: 'register' }">Create an account</RouterLink>
    </p>
  </GuestLayout>
</template>
