<script setup>
import { reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { readError } from '../api/errors'
import campusBg from '../assets/campus-bg.jpeg'
import FormAlert from '../components/FormAlert.vue'
import { safeRedirect } from '../router'
import { useSessionStore } from '../stores/session'

const session = useSessionStore()
const route = useRoute()
const router = useRouter()

const activeRole = ref('student')
const showPassword = ref(false)
const form = reactive({ email: '', password: '', remember: false })
const message = ref('')
const busy = ref(false)

const roles = [
  { id: 'student', label: 'Student / Resident' },
  { id: 'staff', label: 'Staff & Maintenance' },
  { id: 'admin', label: 'Administrator' },
]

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
  <div class="cc-photo-page" :style="{ '--cc-bg-url': `url(${campusBg})` }">
    <div class="cc-photo-scrim">
      <div class="cc-hero-left">
        <h1 class="cc-hero-title">CAMPUSCARE</h1>
        <p class="cc-hero-subtitle">Real-Time Campus Service Management Platform</p>
      </div>

      <div class="cc-card-panel">
        <div class="cc-brand-head">
          <div class="cc-brand-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
              <path
                d="M12 3l7 3v6c0 4.5-3 7.5-7 9-4-1.5-7-4.5-7-9V6l7-3z"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
              <path
                d="M9.5 12.2l1.8 1.8 3.6-4"
                stroke-linecap="round"
                stroke-linejoin="round"
              />
            </svg>
          </div>
          <div>
            <div class="cc-brand-title">CampusCare</div>
            <div class="cc-brand-sub">Campus Service Management</div>
          </div>
        </div>

        <h2 class="cc-heading">Welcome back</h2>
        <p class="cc-subcopy">
          Sign in to report facility issues, track maintenance, and monitor campus SLAs.
        </p>

        <div class="cc-tabs" role="tablist" aria-label="Account role">
          <button
            v-for="role in roles"
            :key="role.id"
            type="button"
            role="tab"
            :aria-selected="activeRole === role.id"
            class="cc-tab"
            :class="{ 'is-active': activeRole === role.id }"
            @click="activeRole = role.id"
          >
            {{ role.label }}
          </button>
        </div>

        <p v-if="route.query.registered" role="status" class="cc-notice">
          Account created. You can sign in once an administrator approves it.
        </p>
        <p v-else-if="route.query.expired" role="status" class="cc-notice">
          Your session has ended. Sign in to continue where you left off.
        </p>

        <form class="cc-form" @submit.prevent="submit">
          <div class="cc-group">
            <label for="cc-email" class="cc-label">Campus Email or ID</label>
            <input
              id="cc-email"
              v-model.trim="form.email"
              class="cc-input"
              type="email"
              placeholder="e.g. s.carter@campus.edu"
              autocomplete="username"
              maxlength="255"
              required
            />
          </div>

          <div class="cc-group">
            <label for="cc-password" class="cc-label">Password</label>
            <div class="cc-pw-box">
              <input
                id="cc-password"
                v-model="form.password"
                class="cc-input cc-input-pw"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="current-password"
                maxlength="72"
                required
              />
              <button
                type="button"
                class="cc-eye-btn"
                :aria-label="showPassword ? 'Hide password' : 'Show password'"
                @click="showPassword = !showPassword"
              >
                {{ showPassword ? 'Hide' : 'Show' }}
              </button>
            </div>
          </div>

          <div class="cc-meta-row">
            <label class="cc-check">
              <input v-model="form.remember" type="checkbox" />
              <span>Keep me signed in</span>
            </label>
            <RouterLink class="cc-link" :to="{ name: 'register' }">Create an account</RouterLink>
          </div>

          <FormAlert :message="message" />

          <button type="submit" class="cc-submit" :disabled="busy">
            {{ busy ? 'Signing in…' : 'Sign In to CampusCare →' }}
          </button>

          <button
            type="button"
            class="cc-sso"
            @click="message = 'Campus SSO is coming soon. Please sign in with your campus email.'"
          >
            Sign in with Campus SSO
          </button>

          <p class="cc-tls">Secure connection via TLS 1.3</p>
        </form>
      </div>
    </div>
  </div>
</template>

<style scoped>
.cc-photo-page {
  position: relative;
  isolation: isolate;
  min-height: 100vh;
  width: 100%;
  overflow: hidden;
  background-color: transparent;
}

.cc-photo-page::before {
  content: '';
  position: fixed;
  inset: -6%;
  z-index: -2;
  background-image: var(--cc-bg-url);
  background-size: cover;
  background-position: center;
  background-repeat: no-repeat;
  filter: saturate(1.04) contrast(1.02) brightness(1.02);
  will-change: transform;
  animation: ccBgDrift 26s ease-in-out infinite alternate;
}

.cc-photo-scrim {
  position: relative;
  z-index: 1;
  min-height: 100vh;
  width: 100%;
  padding: 3rem 4.5%;
  display: grid;
  grid-template-columns: 1.15fr 0.85fr;
  align-items: center;
  gap: 2.5rem;
  background: linear-gradient(
    90deg,
    rgba(15, 23, 42, 0.28) 0%,
    rgba(15, 23, 42, 0.06) 52%,
    rgba(15, 23, 42, 0.1) 100%
  );
  box-sizing: border-box;
}

.cc-hero-left {
  display: flex;
  flex-direction: column;
  justify-content: center;
  animation: ccHeroEnter 0.8s cubic-bezier(0.22, 1, 0.36, 1) 0.12s both;
}

.cc-hero-title {
  margin: 0;
  font-size: clamp(2.4rem, 4.3vw, 3.5rem);
  font-weight: 800;
  letter-spacing: 0.03em;
  color: #ffffff;
  text-shadow: 0 2px 14px rgba(15, 23, 42, 0.42);
}

.cc-hero-subtitle {
  margin: 0.45rem 0 0;
  font-size: 1.05rem;
  font-weight: 500;
  color: #f8fafc;
  text-shadow: 0 1px 10px rgba(15, 23, 42, 0.38);
}

.cc-card-panel {
  width: 100%;
  max-width: 440px;
  justify-self: end;
  background: linear-gradient(
    180deg,
    rgba(246, 248, 250, 0.93) 0%,
    rgba(241, 242, 237, 0.91) 100%
  );
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
  border: 1px solid rgba(255, 255, 255, 0.65);
  border-radius: 18px;
  padding: 2.1rem 2.2rem 1.85rem;
  box-shadow: 0 18px 42px rgba(15, 23, 42, 0.18);
  color: #111827;
  box-sizing: border-box;
  animation: ccCardEnter 0.85s cubic-bezier(0.22, 1, 0.36, 1) 0.2s both;
}

.cc-brand-head {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  margin-bottom: 1.25rem;
}

.cc-brand-icon {
  width: 30px;
  height: 30px;
  border-radius: 8px;
  color: #2563eb;
  display: grid;
  place-items: center;
  flex-shrink: 0;
}

.cc-brand-icon svg {
  width: 26px;
  height: 26px;
}

.cc-brand-title {
  font-size: 1.05rem;
  font-weight: 700;
  color: #111827;
  line-height: 1.15;
}

.cc-brand-sub {
  font-size: 0.72rem;
  color: #6b7280;
}

.cc-heading {
  margin: 0;
  font-size: 1.7rem;
  font-weight: 700;
  color: #111827;
}

.cc-subcopy {
  margin: 0.4rem 0 1.25rem;
  font-size: 0.85rem;
  line-height: 1.45;
  color: #4b5563;
}

.cc-tabs {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 0.25rem;
  padding: 0.25rem;
  border-radius: 10px;
  background: rgba(229, 231, 235, 0.72);
  border: none;
  margin-bottom: 1.2rem;
}

.cc-tab {
  background: transparent;
  border: none;
  border-radius: 8px;
  padding: 0.5rem 0.25rem;
  font-size: 0.73rem;
  font-weight: 600;
  color: #6b7280;
  cursor: pointer;
  transition: background-color 0.18s ease, color 0.18s ease, box-shadow 0.18s ease;
}

.cc-tab.is-active {
  background: #ffffff;
  color: #2563eb;
  box-shadow: 0 1px 3px rgba(15, 23, 42, 0.08);
}

.cc-notice {
  margin: 0 0 1rem;
  padding: 0.65rem 0.8rem;
  border-radius: 10px;
  background: #eff6ff;
  border: 1px solid #bfdbfe;
  color: #1e3a8a;
  font-size: 0.82rem;
}

.cc-form {
  display: flex;
  flex-direction: column;
  gap: 0.85rem;
}

.cc-group {
  display: flex;
  flex-direction: column;
  gap: 0.35rem;
}

.cc-label {
  font-size: 0.78rem;
  font-weight: 600;
  color: #374151;
}

.cc-input {
  width: 100%;
  padding: 0.68rem 0.85rem;
  border-radius: 8px;
  border: 1px solid #d1d5db;
  background: #ffffff;
  color: #111827;
  font-size: 0.88rem;
  box-sizing: border-box;
  transition: border-color 0.18s ease, box-shadow 0.18s ease;
}

.cc-input::placeholder {
  color: #9ca3af;
}

.cc-input:focus {
  outline: none;
  border-color: #2563eb;
  box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14);
}

.cc-pw-box {
  position: relative;
}

.cc-input-pw {
  padding-right: 3.75rem;
}

.cc-eye-btn {
  position: absolute;
  right: 0.65rem;
  top: 50%;
  transform: translateY(-50%);
  background: transparent;
  border: none;
  color: #6b7280;
  font-size: 0.76rem;
  font-weight: 600;
  cursor: pointer;
  transition: color 0.15s ease;
}

.cc-eye-btn:hover {
  color: #111827;
}

.cc-meta-row {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 0.78rem;
}

.cc-check {
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  color: #4b5563;
  cursor: pointer;
}

.cc-link {
  color: #2563eb;
  font-weight: 600;
  text-decoration: none;
}

.cc-link:hover {
  text-decoration: underline;
}

.cc-submit {
  width: 100%;
  padding: 0.78rem 1rem;
  border-radius: 9px;
  border: none;
  background: #2563eb;
  color: #ffffff;
  font-size: 0.9rem;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.18s ease, transform 0.18s ease;
}

.cc-submit:hover:not(:disabled) {
  background: #1d4ed8;
  transform: translateY(-1px);
}

.cc-submit:disabled {
  opacity: 0.65;
  cursor: not-allowed;
}

.cc-sso {
  width: 100%;
  padding: 0.72rem 1rem;
  border-radius: 9px;
  border: 1px solid #d1d5db;
  background: rgba(255, 255, 255, 0.72);
  color: #1f2937;
  font-size: 0.85rem;
  font-weight: 600;
  cursor: pointer;
  transition: background-color 0.18s ease, border-color 0.18s ease;
}

.cc-sso:hover {
  background: #ffffff;
  border-color: #9ca3af;
}

.cc-tls {
  margin: 0.2rem 0 0;
  text-align: center;
  font-size: 0.72rem;
  color: #6b7280;
}

@keyframes ccBgDrift {
  0% {
    transform: scale(1.04) translate3d(-1.5%, -1%, 0);
  }
  50% {
    transform: scale(1.09) translate3d(1%, 0.8%, 0);
  }
  100% {
    transform: scale(1.12) translate3d(2%, -1.2%, 0);
  }
}

@keyframes ccHeroEnter {
  from {
    opacity: 0;
    transform: translateY(14px);
  }
  to {
    opacity: 1;
    transform: translateY(0);
  }
}

@keyframes ccCardEnter {
  from {
    opacity: 0;
    transform: translateY(20px) scale(0.985);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}

@media (prefers-reduced-motion: reduce) {
  .cc-photo-page::before,
  .cc-hero-left,
  .cc-card-panel,
  .cc-tab,
  .cc-input,
  .cc-eye-btn,
  .cc-submit,
  .cc-sso {
    animation: none !important;
    transition: none !important;
    transform: none !important;
  }
}

@media (max-width: 960px) {
  .cc-photo-scrim {
    grid-template-columns: 1fr;
    padding: 2rem 1.25rem;
  }

  .cc-card-panel {
    justify-self: center;
  }
}
</style>