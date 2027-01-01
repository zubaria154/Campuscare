<script setup>
import { computed, nextTick, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppHeader from './components/AppHeader.vue'
import BaseButton from './components/BaseButton.vue'
import { useSessionStore } from './stores/session'

const session = useSessionStore()
const route = useRoute()
const router = useRouter()
const main = ref(null)
const ready = ref(false)
const loadFailed = ref(false)
const reload = () => window.location.reload()

const isFullBleedGuest = computed(() =>
  ['sign-in', 'register', 'not-found', 'no-access'].includes(route.name),
)

router.isReady().then(
  () => (ready.value = true),
  () => {},
)
// Move focus to the new page, so keyboard and screen reader users start in the right place.
router.afterEach(async (to, from, failure) => {
  if (failure || !from.name || to.path === from.path) return
  await nextTick()
  main.value?.focus()
})
// A page chunk can fail to download on a poor connection.
router.onError(() => (loadFailed.value = true))
</script>

<template>
  <a
    href="#main"
    class="sr-only focus:not-sr-only focus:absolute focus:z-10 focus:bg-white focus:p-3"
    >Skip to content</a
  >
  <AppHeader v-if="!isFullBleedGuest" />
  <main
    id="main"
    ref="main"
    tabindex="-1"
    :class="
      isFullBleedGuest
        ? 'min-h-screen w-full outline-none'
        : 'mx-auto max-w-6xl px-4 py-6 outline-none sm:px-8 sm:py-8'
    "
  >
    <section v-if="session.unreachable || loadFailed" class="panel max-w-xl" role="alert">
      <h1 class="text-2xl font-bold">CampusCare is not responding</h1>
      <p class="mt-2 mb-5 text-muted">Check your connection, then reload the page.</p>
      <BaseButton @click="reload">Reload</BaseButton>
    </section>
    <p v-else-if="!ready" role="status" class="text-muted">Loading…</p>
    <RouterView v-else v-slot="{ Component, route: currentRoute }">
      <component :is="Component" :key="currentRoute.path" />
    </RouterView>
  </main>
</template>
