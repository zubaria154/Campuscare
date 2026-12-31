<script setup>
import Reports from './Reports.vue'
import { startLive, connected, unread } from './live'
import { nextTick, onMounted, reactive, ref, watch } from 'vue'
import { api, useSession } from './session'
import { useRouter } from 'vue-router'
const session = useSession(),
  router = useRouter()
watch(
  () => session.user?.id,
  (account, old, cleanup) => {
    if (account) cleanup(startLive(account))
  },
)
watch([() => router.currentRoute.value.path, () => session.user?.id], async () => {
  await nextTick()
  document.title =
    (document.querySelector('h1')?.textContent || 'Campus services') + ' | CampusCare'
  if (session.user) document.getElementById('content')?.focus()
})
function focusContent() {
  document.getElementById('content')?.focus()
}
const links = [
  ['/', 'Report an issue', 'M12 4v16M4 12h16', 'student'],
  ['/issues', 'Work orders', 'M9 5H5v16h14V5h-4M9 3h6v4H9zM9 12h6M9 16h6'],
  ['/dashboard', 'Dashboard', 'M4 20v-6h3v6zM11 20V9h3v11zM18 20V3h3v17z', 'team'],
  ['/operations', 'Administration', 'M12 2l9 4v6q0 6-9 10Q3 18 3 12V6zM8 12l3 3 5-6', 'admin'],
  ['/notifications', 'Notifications', 'M5 15V9a7 7 0 0 1 14 0v6l2 3H3zM10 21h4'],
  ['/profile', 'My profile', 'M7 7a5 5 0 1 0 10 0 5 5 0 1 0-10 0M3 21a9 7 0 0 1 18 0z'],
  ['/students', 'Student accounts', 'M2 8l10-5 10 5-10 5zM6 11v6q6 5 12 0v-6M22 8v9', 'admin'],
  ['/directory', 'Service directory', 'M3 4h18v16H3zM8 4v16M12 9h5M12 14h5', 'admin'],
]
function visibleLinks(role) {
  return links.filter(
    ([, , , audience]) =>
      !audience || audience === role || (audience === 'team' && role !== 'student'),
  )
}
const registering = ref(false),
  notice = ref('')
const form = reactive({ email: '', password: '', remember: false }),
  busy = ref(true),
  error = ref('')
function switchMode() {
  registering.value = !registering.value
  error.value = notice.value = ''
  form.password = form.password_confirmation = form.name = ''
  form.remember = false
}
onMounted(async () => {
  try {
    await session.load()
  } catch (e) {
    if (e.response?.status !== 401) error.value = 'Service unavailable. Try again.'
  } finally {
    busy.value = false
  }
})
async function signIn() {
  busy.value = true
  error.value = ''
  notice.value = ''
  try {
    const { name, email, password, password_confirmation, remember } = form
    if (registering.value) {
      await api.get('/sanctum/csrf-cookie')
      await api.post('/api/v1/register', { name, email, password, password_confirmation })
      switchMode()
      notice.value =
        'Registration received. An administrator must approve your account before you can sign in.'
    } else await session.login({ email, password, remember })
  } catch (e) {
    error.value = e.response?.data?.errors
      ? Object.values(e.response.data.errors).flat().join(' ')
      : registering.value
        ? 'Registration failed. Please try again.'
        : 'Unable to sign in. Check your credentials and account approval.'
  } finally {
    form.password = form.password_confirmation = ''
    busy.value = false
  }
}
async function signOut() {
  try {
    await session.logout()
    form.email = ''
    form.remember = false
    error.value = ''
    await router.replace('/')
  } catch {
    error.value = 'Unable to sign out. Refresh and try again.'
  }
}
</script>
<template>
  <a class="visually-hidden-focusable skip" href="#content" @click.prevent="focusContent"
    >Skip to content</a
  >
  <div class="workspace" :class="{ 'workspace--guest': !session.user }">
    <aside class="rail">
      <strong class="brand">
        <svg aria-hidden="true" viewBox="0 0 80 88" fill="currentColor">
          <path
            d="M40 4L75 24V64L40 84L5 64V24Z"
            stroke="currentColor"
            stroke-width="5"
            fill="none"
          />
          <path
            d="M39 19h14l-3 4 3 4H41v5l24 12H15l24-12zM22 47h6v18h-6zm15 0h6v18h-6zm15 0h6v18h-6zM18 66h44v3H18z"
          /></svg
        >CampusCare
      </strong>
      <nav v-if="session.user" class="workspace__nav" aria-label="Campus services">
        <RouterLink
          v-for="[path, label, icon] in visibleLinks(session.user.role)"
          :key="path"
          class="workspace__link"
          :to="path"
          :class="{
            selected:
              path === '/issues' &&
              ($route.path.startsWith('/issues/') ||
                ($route.path === '/' && session.user.role !== 'student')),
          }"
        >
          <svg
            aria-hidden="true"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="1.8"
            stroke-linejoin="round"
            stroke-linecap="round"
          >
            <path :d="icon" />
          </svg>
          {{ path === '/issues' && session.user.role === 'student' ? 'My reports' : label }}
          <span v-if="path === '/notifications'" class="badge" aria-live="polite">{{
            unread
          }}</span>
        </RouterLink>
        <span class="workspace__live small" :class="{ online: connected }">{{
          connected ? 'Live updates on' : 'Live updates offline'
        }}</span>
        <button class="workspace__link" @click="signOut">
          <svg
            aria-hidden="true"
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            stroke-width="2"
          >
            <path d="M10 4H3v16h7M7 12h14m-6-6 6 6-6 6" /></svg
          >Sign out
        </button>
      </nav>
      <div v-else class="workspace__welcome">
        <strong>Campus maintenance</strong>
        <h2>See an issue?<br />Let us know.</h2>
        <p>Share the location, add a photo and follow the repair from start to finish.</p>
      </div>
    </aside>
    <main id="content" tabindex="-1">
      <p v-if="error" role="alert" class="alert alert-danger">{{ error }}</p>
      <RouterView v-if="session.user && (session.user.role === 'student' || $route.path !== '/')" />
      <Reports v-else-if="session.user" />
      <form v-else class="card signin" @submit.prevent="signIn">
        <h1>{{ registering ? 'Create a student account' : 'CampusCare sign in' }}</h1>
        <p v-if="notice" role="status" class="alert alert-success">{{ notice }}</p>
        <p v-else>
          {{
            registering
              ? 'Student accounts require administrator approval.'
              : 'Report a campus issue or track repair work.'
          }}
        </p>
        <label v-if="registering"
          >Full name<input
            v-model.trim="form.name"
            class="form-control"
            autocomplete="name"
            maxlength="100"
            required
        /></label>
        <label
          >Email<input
            v-model.trim="form.email"
            class="form-control mb-3"
            type="email"
            autocomplete="username"
            required
        /></label>
        <label
          >Password<input
            v-model="form.password"
            class="form-control mb-3"
            type="password"
            :autocomplete="registering ? 'new-password' : 'current-password'"
            :minlength="registering ? 12 : 1"
            required
        /></label>
        <template v-if="registering">
          <small class="mb-2">Use at least 12 characters and no more than 72 bytes.</small>
          <label
            >Confirm password<input
              v-model="form.password_confirmation"
              type="password"
              autocomplete="new-password"
              class="form-control"
              required
          /></label>
        </template>
        <label v-else
          ><input v-model="form.remember" type="checkbox" class="form-check-input" /> Remember me on
          this device</label
        >
        <button class="btn btn-success" :disabled="busy">
          {{ registering ? 'Submit registration' : 'Sign in' }}
        </button>
        <button type="button" class="btn btn-link mt-2" :disabled="busy" @click="switchMode">
          {{ registering ? 'Back to sign in' : 'Create a student account' }}
        </button>
      </form>
    </main>
  </div>
</template>
