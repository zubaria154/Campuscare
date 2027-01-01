<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import BaseButton from '../components/BaseButton.vue'
import FormAlert from '../components/FormAlert.vue'
import FormField from '../components/FormField.vue'
import PhotoPicker from '../components/PhotoPicker.vue'
import { useCategoryStore } from '../stores/categories'
import { useReportDraftStore } from '../stores/reportDraft'
import { useSessionStore } from '../stores/session'
import { PRIORITIES } from '../utils/issues'
import { limitOf, toFormData, validateReport } from '../utils/reportForm'

const router = useRouter()
const session = useSessionStore()
const { role } = session.user ?? { role: 'student' }
const categories = useCategoryStore()
const draft = useReportDraftStore()
draft.claim(session.user.id)
const { form } = draft

const errors = ref({})
const message = ref('')
const categoryError = ref('')
const busy = ref(false)
const preparing = ref(false)
const formElement = ref(null)
const sidebarOpen = ref(false)
const isDark = ref(document.documentElement.dataset.theme === 'dark')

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
            :to="{ name: 'report-new' }"
            class="cc-rail-item is-active"
            title="Submit Issue"
          >
            <span class="cc-rail-icon text-xl leading-none" aria-hidden="true">+</span>
            <span class="cc-rail-label">Submit Issue</span>
          </RouterLink>

          <RouterLink :to="{ name: 'reports' }" class="cc-rail-item" title="All Reports">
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
          <button
            type="button"
            class="cc-rail-item"
            title="Reload Categories"
            @click="loadCategories"
          >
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
            <span class="cc-rail-label">Reload</span>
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

      <!-- Main Content -->
      <main class="cc-main space-y-5">
        <header
          class="cc-glass cc-enter-1 flex flex-wrap items-center justify-between gap-4 rounded-[28px] px-6 py-4"
        >
          <div>
            <p class="text-[11px] font-bold tracking-[0.14em] cc-muted">CAMPUSCARE · NEW REPORT</p>
            <h1 class="text-2xl font-extrabold tracking-tight cc-ink">Report an issue</h1>
            <p class="mt-0.5 text-sm cc-muted">Tell the maintenance team what needs attention.</p>
          </div>

          <div class="flex flex-wrap items-center gap-3">
            <button type="button" class="cc-mode-pill" :aria-pressed="isDark" @click="toggleTheme">
              <span>{{ isDark ? 'Dark' : 'Bright' }}</span>
              <span class="cc-mode-knob" :class="{ 'is-dark': isDark }" />
            </button>

            <RouterLink :to="{ name: 'reports' }" class="cc-back-pill">
              <span class="cc-back-arrow" aria-hidden="true">←</span>
              <span>Back to reports</span>
            </RouterLink>
          </div>
        </header>

        <div class="grid items-start gap-5 lg:grid-cols-[5fr_2fr]">
          <!-- Main Glass Form Card -->
          <form
            ref="formElement"
            class="cc-glass cc-enter-2 space-y-5 rounded-[28px] p-6"
            novalidate
            @submit.prevent="submit"
          >
            <FormField
              v-slot="{ control }"
              class="cc-field-enter"
              label="Issue title"
              :error="errors.title"
            >
              <input
                v-model="form.title"
                v-bind="control"
                class="cc-control"
                placeholder="What needs attention? (e.g., Water fountain not working)"
                :maxlength="limitOf('title')"
                required
                @input="clearError('title')"
              />
            </FormField>

            <FormField
              v-slot="{ control }"
              class="cc-field-enter"
              label="Description"
              :error="errors.description"
            >
              <textarea
                v-model="form.description"
                v-bind="control"
                class="cc-control min-h-[120px] resize-y"
                rows="4"
                placeholder="Describe the problem. Mention exact location and what you saw..."
                :maxlength="limitOf('description')"
                required
                @input="clearError('description')"
              ></textarea>
            </FormField>

            <div class="grid gap-4 sm:grid-cols-2">
              <FormField
                v-slot="{ control }"
                class="cc-field-enter"
                label="Category"
                :error="errors.category_id"
              >
                <select
                  v-model="form.category_id"
                  v-bind="control"
                  class="cc-control"
                  required
                  @change="
                    (clearError('category_id'),
                    draft.applyCategory(categories.find(form.category_id)))
                  "
                >
                  <option value="" disabled>Choose a category</option>
                  <option v-for="item in categories.items" :key="item.id" :value="item.id">
                    {{ item.name }}
                  </option>
                </select>
              </FormField>

              <FormField
                v-slot="{ control }"
                class="cc-field-enter"
                label="Priority"
                :error="errors.priority"
              >
                <select
                  v-model="form.priority"
                  v-bind="control"
                  class="cc-control"
                  @change="draft.priorityChosen = true"
                >
                  <option v-for="[value, label] in PRIORITIES" :key="value" :value="value">
                    {{ label }}
                  </option>
                </select>
              </FormField>
            </div>

            <p v-if="categoryError" role="alert" class="text-sm font-medium cc-danger">
              Categories could not be loaded. {{ categoryError }}
              <button type="button" class="min-h-11 px-2 underline" @click="loadCategories">
                Try again
              </button>
            </p>

            <div class="grid gap-4 sm:grid-cols-3">
              <FormField
                v-slot="{ control }"
                class="cc-field-enter"
                label="Building"
                :error="errors.location_building"
              >
                <input
                  v-model="form.location_building"
                  v-bind="control"
                  class="cc-control"
                  :maxlength="limitOf('location_building')"
                  required
                  @input="clearError('location_building')"
                />
              </FormField>

              <FormField
                v-slot="{ control }"
                class="cc-field-enter"
                label="Floor"
                :error="errors.location_floor"
              >
                <input
                  v-model="form.location_floor"
                  v-bind="control"
                  class="cc-control"
                  :maxlength="limitOf('location_floor')"
                  required
                  @input="clearError('location_floor')"
                />
              </FormField>

              <FormField
                v-slot="{ control }"
                class="cc-field-enter"
                label="Room or area"
                :error="errors.location_room"
              >
                <input
                  v-model="form.location_room"
                  v-bind="control"
                  class="cc-control"
                  :maxlength="limitOf('location_room')"
                  required
                  @input="clearError('location_room')"
                />
              </FormField>
            </div>

            <div class="cc-photo-wrap cc-field-enter">
              <PhotoPicker
                :photo="draft.photo"
                :error="errors.photo"
                @change="draft.setPhoto"
                @error="errors.photo = $event"
                @busy="preparing = $event"
              />
            </div>

            <FormAlert :message="message" />

            <div class="cc-field-enter flex flex-wrap gap-3 pt-1">
              <BaseButton type="submit" class="cc-cta" :disabled="busy || preparing">
                {{ busy ? 'Submitting…' : 'Submit report' }}
              </BaseButton>
              <BaseButton outline class="cc-cancel-btn" :disabled="busy" @click="cancel">
                Cancel
              </BaseButton>
            </div>
          </form>

          <!-- Right Guidance Cards -->
          <aside class="space-y-4 text-sm" aria-label="Help with your report">
            <section class="cc-glass cc-aside-card cc-enter-3 rounded-3xl p-5">
              <h2 class="text-base font-extrabold cc-ink">What to include</h2>
              <p class="mt-2 leading-relaxed cc-muted">
                Give the exact location, when the problem started, and what you saw. A photo is
                helpful but not required.
              </p>
            </section>

            <section class="cc-glass cc-aside-card cc-enter-4 rounded-3xl p-5">
              <h2 class="text-base font-extrabold cc-ink">After you submit</h2>
              <p class="mt-2 leading-relaxed cc-muted">
                Your report starts as Submitted. Follow its progress in My reports.
              </p>
            </section>
          </aside>
        </div>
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
  box-shadow: 0 8px 22px color-mix(in srgb, var(--cc-accent) 26%, transparent);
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
  box-shadow: 0 6px 16px color-mix(in srgb, var(--cc-accent) 18%, transparent);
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
  transition:
    transform 220ms cubic-bezier(0.22, 1, 0.36, 1),
    box-shadow 220ms ease,
    border-color 220ms ease;
}

.cc-aside-card:hover {
  transform: translateY(-3px);
  box-shadow: 0 18px 36px rgba(30, 37, 36, 0.13);
  border-color: color-mix(in srgb, var(--cc-accent) 30%, var(--cc-border));
}

.cc-control {
  width: 100%;
  min-height: 42px;
  padding: 0.55rem 0.9rem;
  border-radius: 12px;
  font-size: 0.9rem;
  color: var(--cc-ink);
  background: var(--cc-control-bg);
  border: 1px solid var(--cc-control-border);
  outline: none;
  transition:
    border-color 180ms ease,
    box-shadow 200ms ease,
    transform 180ms ease,
    background-color 180ms ease;
}

.cc-control::placeholder {
  color: var(--cc-muted);
  opacity: 0.85;
}

.cc-control:hover {
  border-color: color-mix(in srgb, var(--cc-accent) 45%, var(--cc-control-border));
}

.cc-control:focus {
  border-color: var(--cc-accent);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--cc-accent) 18%, transparent);
  transform: translateY(-1px);
}

.cc-photo-wrap {
  padding: 1rem;
  border-radius: 18px;
  border: 1.5px dashed var(--cc-control-border);
  background: color-mix(in srgb, var(--cc-control-bg) 55%, transparent);
  transition:
    border-color 200ms ease,
    background-color 200ms ease,
    transform 200ms ease;
}

.cc-photo-wrap:hover,
.cc-photo-wrap:focus-within {
  border-color: var(--cc-accent);
  background: color-mix(in srgb, var(--cc-accent) 6%, var(--cc-control-bg));
  transform: translateY(-1px);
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
    box-shadow 180ms ease,
    border-color 180ms ease;
}
.cc-mode-pill:hover {
  transform: translateY(-1px);
  box-shadow: 0 6px 14px rgba(30, 37, 36, 0.1);
  border-color: color-mix(in srgb, var(--cc-accent) 40%, var(--cc-control-border));
}
.cc-mode-pill:active {
  transform: translateY(0) scale(0.98);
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
  min-height: 44px;
  padding: 0 1.45rem !important;
  border-radius: 14px !important;
  font-weight: 700 !important;
  background: var(--cc-accent) !important;
  color: #faf2e8 !important;
  border: 1px solid color-mix(in srgb, #ffffff 22%, transparent) !important;
  box-shadow: 0 8px 22px color-mix(in srgb, var(--cc-accent) 42%, transparent);
  transition:
    transform 180ms ease,
    box-shadow 180ms ease,
    filter 180ms ease !important;
}
.cc-cta:hover:not(:disabled) {
  transform: translateY(-2px);
  filter: brightness(1.06);
  box-shadow: 0 12px 26px color-mix(in srgb, var(--cc-accent) 50%, transparent) !important;
}
.cc-cta:active:not(:disabled) {
  transform: translateY(0) scale(0.98) !important;
}

.cc-cancel-btn {
  min-height: 44px;
  padding: 0 1.35rem !important;
  border-radius: 14px !important;
  font-weight: 700 !important;
  color: var(--cc-ink) !important;
  border-color: var(--cc-control-border) !important;
  background: var(--cc-control-bg) !important;
  transition:
    transform 180ms ease,
    border-color 180ms ease,
    background-color 180ms ease !important;
}
.cc-cancel-btn:hover:not(:disabled) {
  transform: translateY(-1px);
  border-color: color-mix(in srgb, var(--cc-accent) 45%, var(--cc-control-border)) !important;
}
.cc-cancel-btn:active:not(:disabled) {
  transform: translateY(0) scale(0.98) !important;
}

.cc-ink {
  color: var(--cc-ink);
}
.cc-muted {
  color: var(--cc-muted);
}
.cc-danger {
  color: var(--cc-terracotta);
}

/* Keyframes */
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

.cc-enter-1 {
  opacity: 0;
  animation: ccFadeUp 0.45s cubic-bezier(0.22, 1, 0.36, 1) forwards;
}
.cc-enter-2 {
  opacity: 0;
  animation: ccFadeUp 0.52s cubic-bezier(0.22, 1, 0.36, 1) 0.08s forwards;
}
.cc-enter-3 {
  opacity: 0;
  animation: ccFadeUp 0.52s cubic-bezier(0.22, 1, 0.36, 1) 0.18s forwards;
}
.cc-enter-4 {
  opacity: 0;
  animation: ccFadeUp 0.52s cubic-bezier(0.22, 1, 0.36, 1) 0.28s forwards;
}

.cc-field-enter {
  opacity: 0;
  animation: ccFadeUp 0.44s cubic-bezier(0.22, 1, 0.36, 1) forwards;
}
.cc-field-enter:nth-child(1) {
  animation-delay: 0.14s;
}
.cc-field-enter:nth-child(2) {
  animation-delay: 0.2s;
}
.cc-field-enter:nth-child(3) {
  animation-delay: 0.26s;
}
.cc-field-enter:nth-child(5) {
  animation-delay: 0.32s;
}
.cc-field-enter:nth-child(6) {
  animation-delay: 0.38s;
}
.cc-field-enter:nth-child(7) {
  animation-delay: 0.44s;
}

@media (prefers-reduced-motion: reduce) {
  .cc-orb,
  .cc-enter-1,
  .cc-enter-2,
  .cc-enter-3,
  .cc-enter-4,
  .cc-field-enter {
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
