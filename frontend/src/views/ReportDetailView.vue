<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import CommentThread from '../components/CommentThread.vue'
import IssuePhoto from '../components/IssuePhoto.vue'
import StatusBadge from '../components/StatusBadge.vue'
import { useComments } from '../composables/useComments'
import { useCategoryStore } from '../stores/categories'
import { useSessionStore } from '../stores/session'
import { buildTimeline, formatTime, issueCode, placeOf, priorityLabel } from '../utils/issues'

const route = useRoute()
const router = useRouter()
const id = Number(route.params.id)
// Read once. The page stays on screen for a moment after signing out clears the user.
const session = useSessionStore()
const { role } = session.user ?? { role: 'student' }
const categories = useCategoryStore()
const { loaded, loadError, publicThreads, internalThreads, ...comments } = useComments(id)

const issue = ref(null)
const message = ref('')
const sidebarOpen = ref(false)
const isDark = ref(document.documentElement.dataset.theme === 'dark')

const timeline = computed(() => buildTimeline(issue.value))
const justSubmitted = window.history.state?.submitted === id
const summary = computed(() =>
  [
    categories.find(issue.value.category_id)?.name,
    `${priorityLabel(issue.value.priority)} priority`,
  ]
    .filter(Boolean)
    .join(' · '),
)

function applyTheme(dark) {
  isDark.value = dark
  document.documentElement.dataset.theme = dark ? 'dark' : 'light'
}

function toggleTheme() {
  applyTheme(!isDark.value)
}

let prevBodyOverflow = ''
onMounted(() => {
  prevBodyOverflow = document.body.style.overflow
  document.body.style.overflow = 'hidden'
  applyTheme(isDark.value)
})

onBeforeUnmount(() => {
  document.body.style.overflow = prevBodyOverflow
})

async function load() {
  message.value = ''
  // The category name is a detail. The report still opens without it.
  categories.load().catch(() => {})
  try {
    issue.value = (await api.get(`/issues/${id}`)).data
    comments.load()
  } catch (error) {
    message.value = readError(error).message
  }
}
load()

function signOut() {
  session.clear?.()
  router.push({ name: 'login' }).catch(() => {})
}
</script>

<template>
  <div class="cc-shell" :data-theme="isDark ? 'dark' : 'light'">
    <div class="cc-backdrop" aria-hidden="true">
      <span class="cc-orb cc-orb-1" />
      <span class="cc-orb cc-orb-2" />
      <span class="cc-orb cc-orb-3" />
      <span class="cc-orb cc-orb-4" />
    </div>

    <div class="cc-layout">
      <!-- Floating Collapsible Pill Sidebar -->
      <aside class="cc-rail" :class="{ 'is-open': sidebarOpen }" aria-label="Primary navigation">
        <button
          type="button"
          class="cc-rail-toggle"
          :aria-expanded="sidebarOpen"
          :aria-label="sidebarOpen ? 'Collapse sidebar' : 'Expand sidebar'"
          @click="sidebarOpen = !sidebarOpen"
        >
          <span class="cc-chevron" :class="{ 'is-open': sidebarOpen }">›</span>
        </button>

        <nav class="cc-rail-group">
          <RouterLink :to="{ name: 'reports' }" class="cc-rail-item" title="Dashboard">
            <span class="cc-rail-icon" aria-hidden="true">
              <svg
                viewBox="0 0 24 24"
                width="18"
                height="18"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <rect x="3" y="12" width="4" height="8" rx="1" />
                <rect x="10" y="7" width="4" height="13" rx="1" />
                <rect x="17" y="4" width="4" height="16" rx="1" />
              </svg>
            </span>
            <span class="cc-rail-label">Dashboard</span>
          </RouterLink>

          <RouterLink
            v-if="role === 'student'"
            :to="{ name: 'report-new' }"
            class="cc-rail-item"
            title="Submit Issue"
          >
            <span class="cc-rail-icon text-xl leading-none" aria-hidden="true">+</span>
            <span class="cc-rail-label">Submit Issue</span>
          </RouterLink>

          <RouterLink :to="{ name: 'reports' }" class="cc-rail-item is-active" title="All Reports">
            <span class="cc-rail-icon" aria-hidden="true">
              <svg
                viewBox="0 0 24 24"
                width="18"
                height="18"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <rect x="4" y="4" width="6" height="6" rx="1.5" />
                <rect x="14" y="4" width="6" height="6" rx="1.5" />
                <rect x="4" y="14" width="6" height="6" rx="1.5" />
                <rect x="14" y="14" width="6" height="6" rx="1.5" />
              </svg>
            </span>
            <span class="cc-rail-label">All Reports</span>
          </RouterLink>
        </nav>

        <div class="cc-rail-footer">
          <button type="button" class="cc-rail-item" title="Refresh" @click="load">
            <span class="cc-rail-icon" aria-hidden="true">
              <svg
                viewBox="0 0 24 24"
                width="18"
                height="18"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <path d="M18 8a6 6 0 0 0-12 0c0 7-3 9-3 9h18s-3-2-3-9" />
                <path d="M13.73 21a2 2 0 0 1-3.46 0" />
              </svg>
            </span>
            <span class="cc-rail-label">Refresh</span>
          </button>

          <button type="button" class="cc-rail-item" title="Toggle Theme" @click="toggleTheme">
            <span class="cc-rail-icon" aria-hidden="true">
              <svg
                viewBox="0 0 24 24"
                width="18"
                height="18"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
              >
                <circle cx="12" cy="12" r="3" />
                <path
                  d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"
                />
              </svg>
            </span>
            <span class="cc-rail-label">{{ isDark ? 'Bright Mode' : 'Dark Mode' }}</span>
          </button>

          <div class="cc-rail-divider" />

          <button type="button" class="cc-avatar-pill" title="Sign out" @click="signOut">
            <span class="cc-avatar">AN</span>
            <span class="cc-rail-meta">
              <strong>{{ session.user?.name || 'Campus User' }}</strong>
              <small class="capitalize">{{ role }} · Sign out</small>
            </span>
          </button>
        </div>
      </aside>

      <!-- Main Detail Content -->
      <main class="cc-main space-y-5">
        <div v-if="message" class="cc-glass cc-enter-1 rounded-[28px] p-6" role="alert">
          <h1 class="text-xl font-extrabold cc-ink">Report unavailable</h1>
          <p class="mt-1 cc-muted">{{ message }}</p>
          <div class="mt-4 flex flex-wrap gap-3">
            <BaseButton class="cc-cta" @click="load">Try again</BaseButton>
            <BaseButton outline class="cc-back-pill" :to="{ name: 'reports' }"
              >Back to reports</BaseButton
            >
          </div>
        </div>

        <p v-else-if="!issue" role="status" class="cc-glass cc-enter-1 rounded-[28px] p-6 cc-muted">
          Loading report…
        </p>

        <template v-else>
          <div
            v-if="justSubmitted"
            role="status"
            class="cc-glass cc-banner cc-enter-1 flex items-center gap-3 rounded-[22px] px-5 py-3.5 text-sm font-semibold cc-ink"
          >
            <span class="cc-check-badge" aria-hidden="true">✓</span>
            <span>
              Report submitted. Its reference is
              <strong class="whitespace-nowrap cc-accent">{{ issueCode(issue.id) }}.</strong>
            </span>
          </div>

          <header
            class="cc-glass cc-enter-2 flex flex-wrap items-center justify-between gap-4 rounded-[28px] px-6 py-4"
          >
            <div>
              <p class="text-[11px] font-bold uppercase tracking-[0.14em] cc-muted">
                {{ role }} / {{ issueCode(issue.id) }}
              </p>
              <h1 class="text-2xl font-extrabold tracking-tight cc-ink">{{ issue.title }}</h1>
              <p class="mt-0.5 text-sm cc-muted">{{ placeOf(issue) }}</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
              <button
                type="button"
                class="cc-mode-pill"
                :aria-pressed="isDark"
                @click="toggleTheme"
              >
                <span>{{ isDark ? 'Dark' : 'Bright' }}</span>
                <span class="cc-mode-knob" :class="{ 'is-dark': isDark }" />
              </button>

              <RouterLink :to="{ name: 'reports' }" class="cc-back-pill">
                <span class="cc-back-arrow" aria-hidden="true">←</span>
                <span>Back to reports</span>
              </RouterLink>
            </div>
          </header>

          <!-- On a phone the comments come last, below the timeline. -->
          <div class="grid items-start gap-5 lg:grid-cols-[2fr_1fr] lg:grid-rows-[auto_1fr]">
            <section class="cc-glass cc-card cc-enter-3 rounded-[28px] p-6" aria-label="Details">
              <p class="flex flex-wrap items-center gap-3 text-sm cc-muted">
                <StatusBadge class="cc-ink" :status="issue.status" />
                <span>{{ summary }}</span>
              </p>
              <p class="mt-4 max-w-prose whitespace-pre-line break-words leading-relaxed cc-ink">
                {{ issue.description }}
              </p>
              <div v-if="issue.attachments?.length" class="mt-5 space-y-3">
                <IssuePhoto v-for="file in issue.attachments" :key="file.id" :url="file.url" />
              </div>
            </section>

            <div class="space-y-5 lg:col-start-2 lg:row-span-2 lg:row-start-1">
              <section class="cc-glass cc-card cc-enter-4 rounded-[28px] p-6">
                <h2 class="text-base font-extrabold cc-ink">Status timeline</h2>
                <ol class="cc-timeline mt-4 text-sm">
                  <li
                    v-for="(step, idx) in timeline"
                    :key="step.key"
                    :aria-current="step.current ? 'step' : undefined"
                    class="cc-step"
                    :class="{
                      'is-current': step.current,
                      'is-done': Boolean(step.at) && !step.current,
                    }"
                    :style="{ '--step-delay': `${0.26 + idx * 0.07}s` }"
                  >
                    <span class="cc-step-node" aria-hidden="true" />
                    <div class="flex flex-1 items-start justify-between gap-4">
                      <span :class="step.current ? 'font-bold cc-ink' : 'cc-muted'">
                        {{ step.label }}
                      </span>
                      <span class="text-right font-semibold cc-ink">
                        <span v-if="step.current" class="block text-xs cc-accent">Current</span>
                        <time v-if="step.at" class="text-xs cc-muted" :datetime="step.at">
                          {{ formatTime(step.at) }}
                        </time>
                        <template v-else-if="!step.current">
                          <span class="text-xs cc-muted">Pending</span>
                        </template>
                      </span>
                    </div>
                  </li>
                </ol>
              </section>

              <section
                v-if="role !== 'student' && loaded"
                class="cc-glass cc-card cc-enter-5 rounded-[28px] p-6"
              >
                <h2 class="text-base font-extrabold cc-ink">Internal notes</h2>
                <p class="mt-1 text-sm cc-muted">
                  Visible only to maintenance staff and administrators.
                </p>
                <div class="cc-thread mt-4">
                  <CommentThread internal :threads="internalThreads" :post="comments.post" />
                </div>
              </section>
            </div>

            <section class="cc-glass cc-card cc-enter-5 rounded-[28px] p-6">
              <h2 class="text-base font-extrabold cc-ink">Comments</h2>
              <p class="mt-1 text-sm cc-muted">Visible to the reporter and service team.</p>
              <div v-if="loadError" role="alert" class="mt-4">
                <p class="text-sm font-medium cc-danger">
                  Comments could not be loaded. {{ loadError }}
                </p>
                <BaseButton class="cc-back-pill mt-3" outline @click="comments.load">
                  Try again
                </BaseButton>
              </div>
              <p v-else-if="!loaded" role="status" class="mt-4 text-sm cc-muted">
                Loading comments…
              </p>
              <div v-else class="cc-thread mt-4">
                <CommentThread :threads="publicThreads" :post="comments.post" />
              </div>
            </section>
          </div>
        </template>
      </main>
    </div>
  </div>
</template>

<style scoped>
.cc-shell {
  --cc-bg: #faf2e8;
  --cc-glass: rgba(250, 242, 232, 0.88);
  --cc-border: rgba(110, 97, 88, 0.2);
  --cc-ink: #1e2524;
  --cc-muted: #6e6158;
  --cc-accent: #1b4948;
  --cc-terracotta: #a64b3a;
  --cc-amber: #c28149;
  --cc-moss: #2e6f40;
  --cc-control-bg: rgba(255, 255, 255, 0.78);
  --cc-control-border: rgba(110, 97, 88, 0.28);
  --cc-orb-1: rgba(166, 75, 58, 0.24);
  --cc-orb-2: rgba(194, 129, 73, 0.22);
  --cc-orb-3: rgba(212, 157, 107, 0.24);
  --cc-orb-4: rgba(27, 73, 72, 0.26);

  position: fixed;
  inset: 0;
  z-index: 40;
  overflow-y: auto;
  overflow-x: hidden;
  color: var(--cc-ink);
  background: var(--cc-bg);
}

.cc-shell[data-theme='dark'] {
  --cc-bg: #151a19;
  --cc-glass: rgba(30, 37, 36, 0.84);
  --cc-border: rgba(250, 242, 232, 0.16);
  --cc-ink: #faf2e8;
  --cc-muted: #cbbba9;
  --cc-accent: #4f8a87;
  --cc-terracotta: #d4725e;
  --cc-amber: #dca068;
  --cc-moss: #4ea869;
  --cc-control-bg: rgba(250, 242, 232, 0.1);
  --cc-control-border: rgba(250, 242, 232, 0.22);
  --cc-orb-1: rgba(166, 75, 58, 0.28);
  --cc-orb-2: rgba(194, 129, 73, 0.2);
  --cc-orb-3: rgba(46, 111, 64, 0.22);
  --cc-orb-4: rgba(27, 73, 72, 0.42);
}

.cc-backdrop {
  position: fixed;
  inset: 0;
  pointer-events: none;
  z-index: 0;
  overflow: hidden;
}

.cc-orb {
  position: absolute;
  border-radius: 999px;
  filter: blur(88px);
  will-change: transform;
}

.cc-orb-1 {
  width: 50vw;
  height: 50vw;
  left: -14vw;
  top: -12vw;
  background: var(--cc-orb-1);
  animation: ccOrbDriftA 18s ease-in-out infinite alternate;
}
.cc-orb-2 {
  width: 46vw;
  height: 46vw;
  left: 32vw;
  top: -18vw;
  background: var(--cc-orb-2);
  animation: ccOrbDriftB 22s ease-in-out infinite alternate;
}
.cc-orb-3 {
  width: 42vw;
  height: 42vw;
  right: -12vw;
  top: 6vw;
  background: var(--cc-orb-3);
  animation: ccOrbDriftA 20s ease-in-out infinite alternate-reverse;
}
.cc-orb-4 {
  width: 52vw;
  height: 52vw;
  right: -10vw;
  bottom: -24vw;
  background: var(--cc-orb-4);
  animation: ccOrbDriftB 24s ease-in-out infinite alternate-reverse;
}

.cc-layout {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: flex-start;
  gap: 1.5rem;
  min-height: 100vh;
  padding: 1.25rem;
}

/* Floating Collapsible Pill Sidebar */
.cc-rail {
  position: sticky;
  top: 1.25rem;
  width: 72px;
  height: calc(100vh - 2.5rem);
  flex-shrink: 0;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: space-between;
  padding: 1rem 0;
  border-radius: 999px;
  background: var(--cc-glass);
  border: 1px solid var(--cc-border);
  backdrop-filter: blur(20px);
  -webkit-backdrop-filter: blur(20px);
  box-shadow: 0 14px 36px rgba(30, 37, 36, 0.12);
  transition:
    width 260ms cubic-bezier(0.22, 1, 0.36, 1),
    border-radius 260ms ease,
    padding 260ms ease;
}

.cc-rail.is-open {
  width: 224px;
  align-items: stretch;
  border-radius: 32px;
  padding: 1.1rem 0.85rem;
}

.cc-rail-toggle {
  position: absolute;
  top: 68px;
  right: -15px;
  transform: translateY(-50%);
  z-index: 2;
  width: 30px;
  height: 30px;
  border-radius: 999px;
  display: grid;
  place-items: center;
  background: var(--cc-glass);
  border: 1px solid var(--cc-control-border);
  color: var(--cc-ink);
  box-shadow: 0 6px 18px rgba(30, 37, 36, 0.16);
  cursor: pointer;
  transition:
    transform 200ms cubic-bezier(0.22, 1, 0.36, 1),
    box-shadow 200ms ease,
    border-color 200ms ease;
}

.cc-rail-toggle:hover {
  transform: translateY(-50%) scale(1.08);
  border-color: var(--cc-accent);
}

.cc-chevron {
  display: block;
  font-size: 1.15rem;
  line-height: 1;
  transform: translateX(0.5px);
  transition: transform 240ms cubic-bezier(0.22, 1, 0.36, 1);
}
.cc-chevron.is-open {
  transform: rotate(180deg);
}

.cc-rail-group,
.cc-rail-footer {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 0.55rem;
  width: 100%;
}

.cc-rail.is-open .cc-rail-group,
.cc-rail.is-open .cc-rail-footer {
  align-items: stretch;
}

.cc-rail-item {
  width: 48px;
  height: 48px;
  margin-inline: auto;
  display: grid;
  place-items: center;
  padding: 0;
  border-radius: 999px;
  color: var(--cc-muted);
  font-size: 0.85rem;
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  transition:
    background-color 180ms ease,
    color 180ms ease,
    transform 180ms ease;
}

.cc-rail.is-open .cc-rail-item {
  width: 100%;
  margin-inline: 0;
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 0.75rem;
  padding: 0 0.9rem;
}

.cc-rail-item.is-active {
  background: color-mix(in srgb, var(--cc-accent) 16%, transparent);
  color: var(--cc-accent);
  border: 1px solid color-mix(in srgb, var(--cc-accent) 34%, transparent);
}

.cc-rail-item:not(.is-active):hover {
  background: color-mix(in srgb, var(--cc-ink) 8%, transparent);
  color: var(--cc-ink);
  transform: translateX(2px);
}

.cc-rail-icon {
  width: 20px;
  height: 20px;
  display: grid;
  place-items: center;
  flex-shrink: 0;
}
.cc-rail-label,
.cc-rail-meta {
  display: none;
}
.cc-rail.is-open .cc-rail-label,
.cc-rail.is-open .cc-rail-meta {
  display: flex;
}

.cc-rail-divider {
  width: 34px;
  height: 1px;
  margin: 0.25rem auto;
  background: var(--cc-border);
}
.cc-rail.is-open .cc-rail-divider {
  width: 100%;
}

.cc-avatar-pill {
  width: 48px;
  height: 48px;
  margin-inline: auto;
  display: grid;
  place-items: center;
  padding: 0;
  border-radius: 999px;
  text-align: left;
  color: var(--cc-ink);
  cursor: pointer;
  transition: transform 180ms ease;
}

.cc-avatar-pill:hover {
  transform: scale(1.04);
}

.cc-rail.is-open .cc-avatar-pill {
  width: 100%;
  height: auto;
  margin-inline: 0;
  display: flex;
  align-items: center;
  justify-content: flex-start;
  gap: 0.65rem;
  padding: 0.25rem 0.5rem 0.25rem 0.25rem;
}

.cc-avatar {
  width: 44px;
  height: 44px;
  flex-shrink: 0;
  border-radius: 999px;
  display: grid;
  place-items: center;
  font-size: 0.82rem;
  font-weight: 800;
  background: color-mix(in srgb, var(--cc-amber) 24%, var(--cc-glass));
  color: var(--cc-terracotta);
  border: 1px solid color-mix(in srgb, var(--cc-terracotta) 32%, transparent);
}

.cc-rail-meta {
  flex-direction: column;
  line-height: 1.2;
}
.cc-rail-meta strong {
  font-size: 0.82rem;
}
.cc-rail-meta small {
  font-size: 0.72rem;
  color: var(--cc-muted);
}

.cc-main {
  flex: 1;
  min-width: 0;
}

.cc-glass {
  background: var(--cc-glass);
  border: 1px solid var(--cc-border);
  backdrop-filter: blur(18px);
  -webkit-backdrop-filter: blur(18px);
  box-shadow: 0 12px 30px rgba(30, 37, 36, 0.08);
}

.cc-card {
  transition:
    transform 220ms cubic-bezier(0.22, 1, 0.36, 1),
    box-shadow 220ms ease,
    border-color 220ms ease;
}

.cc-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 18px 36px rgba(30, 37, 36, 0.13);
  border-color: color-mix(in srgb, var(--cc-accent) 30%, var(--cc-border));
}

.cc-banner {
  border-color: color-mix(in srgb, var(--cc-amber) 45%, var(--cc-border));
  background: color-mix(in srgb, var(--cc-amber) 14%, var(--cc-glass));
}

.cc-check-badge {
  width: 24px;
  height: 24px;
  border-radius: 999px;
  display: grid;
  place-items: center;
  font-size: 0.78rem;
  font-weight: 800;
  color: #faf2e8;
  background: var(--cc-terracotta);
  flex-shrink: 0;
}

.cc-mode-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.55rem;
  min-height: 40px;
  padding: 0 0.9rem;
  border-radius: 999px;
  font-size: 0.78rem;
  font-weight: 700;
  background: var(--cc-control-bg);
  border: 1px solid var(--cc-control-border);
  color: var(--cc-ink);
  cursor: pointer;
  transition:
    transform 180ms ease,
    box-shadow 180ms ease;
}
.cc-mode-pill:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 14px rgba(30, 37, 36, 0.1);
}

.cc-mode-knob {
  width: 14px;
  height: 14px;
  border-radius: 999px;
  background: var(--cc-amber);
  transform: translateX(0);
  transition:
    transform 240ms cubic-bezier(0.22, 1, 0.36, 1),
    background-color 180ms ease;
}
.cc-mode-knob.is-dark {
  transform: translateX(6px);
  background: var(--cc-accent);
}

.cc-back-pill {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  min-height: 40px;
  padding: 0 1rem;
  border-radius: 12px;
  font-size: 0.82rem;
  font-weight: 700;
  color: var(--cc-ink);
  background: var(--cc-control-bg);
  border: 1px solid var(--cc-control-border);
  transition:
    transform 180ms ease,
    border-color 180ms ease,
    box-shadow 180ms ease;
}
.cc-back-arrow {
  display: inline-block;
  transition: transform 180ms ease;
}
.cc-back-pill:hover {
  transform: translateY(-1px);
  border-color: var(--cc-accent);
  box-shadow: 0 6px 14px rgba(30, 37, 36, 0.08);
}
.cc-back-pill:hover .cc-back-arrow {
  transform: translateX(-3px);
}

.cc-cta {
  min-height: 42px;
  padding: 0 1.35rem !important;
  border-radius: 14px !important;
  font-weight: 700 !important;
  background: var(--cc-accent) !important;
  color: #faf2e8 !important;
}

/* Status timeline */
.cc-timeline {
  position: relative;
  list-style: none;
  padding: 0;
}

.cc-step {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 0.85rem;
  padding: 0.8rem 0.5rem 0.8rem 1.35rem;
  border-top: 1px solid var(--cc-border);
  opacity: 0;
  animation: ccFadeUp 0.45s cubic-bezier(0.22, 1, 0.36, 1) var(--step-delay, 0.25s) forwards;
  transition:
    background-color 180ms ease,
    transform 180ms ease;
  border-radius: 10px;
}

.cc-step:first-child {
  border-top: none;
}

.cc-step::before {
  content: '';
  position: absolute;
  left: 0.6rem;
  top: 1.45rem;
  bottom: -0.95rem;
  width: 2px;
  background: var(--cc-border);
}

.cc-step:last-child::before {
  display: none;
}

.cc-step-node {
  position: absolute;
  left: 0.3rem;
  top: 1.05rem;
  width: 10px;
  height: 10px;
  border-radius: 999px;
  background: var(--cc-border);
  border: 2px solid var(--cc-glass);
}

.cc-step.is-done .cc-step-node {
  background: var(--cc-moss);
}

.cc-step.is-current .cc-step-node {
  background: var(--cc-accent);
  box-shadow: 0 0 0 0 color-mix(in srgb, var(--cc-accent) 45%, transparent);
  animation: ccNodePulse 2s ease-in-out infinite;
}

.cc-step:hover {
  background: color-mix(in srgb, var(--cc-accent) 6%, transparent);
  transform: translateX(3px);
}

/* Style inner CommentThread controls cleanly without changing its logic */
.cc-thread :deep(textarea) {
  width: 100%;
  border-radius: 12px;
  padding: 0.65rem 0.9rem;
  color: var(--cc-ink);
  background: var(--cc-control-bg);
  border: 1px solid var(--cc-control-border);
  outline: none;
  transition:
    border-color 180ms ease,
    box-shadow 180ms ease;
}

.cc-thread :deep(textarea:focus) {
  border-color: var(--cc-accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--cc-accent) 18%, transparent);
}

.cc-thread :deep(button[type='submit']) {
  border-radius: 12px;
  background: var(--cc-accent);
  color: #faf2e8;
  font-weight: 700;
  transition:
    transform 180ms ease,
    filter 180ms ease,
    box-shadow 180ms ease;
}

.cc-thread :deep(button[type='submit']:hover:not(:disabled)) {
  transform: translateY(-2px);
  filter: brightness(1.06);
  box-shadow: 0 10px 20px color-mix(in srgb, var(--cc-accent) 38%, transparent);
}

.cc-ink {
  color: var(--cc-ink);
}
.cc-muted {
  color: var(--cc-muted);
}
.cc-accent {
  color: var(--cc-accent);
}
.cc-danger {
  color: var(--cc-terracotta);
}

@keyframes ccFadeUp {
  from {
    opacity: 0;
    transform: translateY(14px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes ccOrbDriftA {
  from {
    transform: translate3d(0, 0, 0) scale(1);
  }
  to {
    transform: translate3d(3.5vw, 2.5vw, 0) scale(1.06);
  }
}

@keyframes ccOrbDriftB {
  from {
    transform: translate3d(0, 0, 0) scale(1);
  }
  to {
    transform: translate3d(-3vw, 3vw, 0) scale(0.95);
  }
}

@keyframes ccNodePulse {
  0%,
  100% {
    box-shadow: 0 0 0 0 color-mix(in srgb, var(--cc-accent) 50%, transparent);
  }
  50% {
    box-shadow: 0 0 0 7px color-mix(in srgb, var(--cc-accent) 0%, transparent);
  }
}

.cc-enter-1 {
  opacity: 0;
  animation: ccFadeUp 0.44s cubic-bezier(0.22, 1, 0.36, 1) forwards;
}
.cc-enter-2 {
  opacity: 0;
  animation: ccFadeUp 0.48s cubic-bezier(0.22, 1, 0.36, 1) 0.08s forwards;
}
.cc-enter-3 {
  opacity: 0;
  animation: ccFadeUp 0.52s cubic-bezier(0.22, 1, 0.36, 1) 0.16s forwards;
}
.cc-enter-4 {
  opacity: 0;
  animation: ccFadeUp 0.52s cubic-bezier(0.22, 1, 0.36, 1) 0.24s forwards;
}
.cc-enter-5 {
  opacity: 0;
  animation: ccFadeUp 0.52s cubic-bezier(0.22, 1, 0.36, 1) 0.32s forwards;
}

@media (prefers-reduced-motion: reduce) {
  .cc-orb,
  .cc-step.is-current .cc-step-node,
  .cc-enter-1,
  .cc-enter-2,
  .cc-enter-3,
  .cc-enter-4,
  .cc-enter-5,
  .cc-step {
    animation: none !important;
    opacity: 1 !important;
    transform: none !important;
  }
}

@media (max-width: 768px) {
  .cc-layout {
    flex-direction: column;
  }
  .cc-rail {
    position: static;
    width: 100%;
    height: auto;
    flex-direction: row;
    padding: 0.5rem 0.75rem;
    border-radius: 28px;
  }
  .cc-rail-toggle,
  .cc-rail-divider {
    display: none;
  }
  .cc-rail-group,
  .cc-rail-footer {
    flex-direction: row;
    align-items: center;
    width: auto;
  }
}
</style>
