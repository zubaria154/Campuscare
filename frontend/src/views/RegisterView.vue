<script setup>
import { nextTick, onMounted, reactive, ref } from 'vue'
import { useRouter } from 'vue-router'
import { api } from '../api/client'
import { readError } from '../api/errors'
import campusBg from '../assets/campus-bg.jpeg'
import FormAlert from '../components/FormAlert.vue'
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
const showPassword = ref(false)
const showConfirm = ref(false)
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

        <h2 class="cc-heading">Create an account</h2>
        <p class="cc-subcopy">Student and campus resident registration.</p>

        <form ref="formElement" class="cc-form" @submit.prevent="submit">
          <div class="cc-group">
            <label for="cc-name" class="cc-label">Full name</label>
            <input
              id="cc-name"
              v-model.trim="form.name"
              class="cc-input"
              :class="{ 'is-invalid': errors.name }"
              :aria-invalid="!!errors.name"
              autocomplete="name"
              placeholder="e.g. Sam Carter"
              maxlength="255"
              required
            />
            <p v-if="errors.name" class="cc-error">{{ errors.name }}</p>
          </div>

          <div class="cc-group">
            <label for="cc-email" class="cc-label">Campus email</label>
            <input
              id="cc-email"
              v-model.trim="form.email"
              class="cc-input"
              :class="{ 'is-invalid': errors.email }"
              :aria-invalid="!!errors.email"
              type="email"
              autocomplete="username"
              placeholder="e.g. s.carter@campus.edu"
              maxlength="255"
              required
            />
            <p v-if="errors.email" class="cc-error">{{ errors.email }}</p>
          </div>

          <div class="cc-group">
            <label for="cc-dept" class="cc-label">Department (optional)</label>
            <select
              id="cc-dept"
              v-model="form.department_id"
              class="cc-input"
              :class="{ 'is-invalid': errors.department_id }"
              :aria-invalid="!!errors.department_id"
            >
              <option value="">Select department</option>
              <option v-for="item in departments" :key="item.id" :value="item.id">
                {{ item.name }}
              </option>
            </select>
            <p v-if="errors.department_id" class="cc-error">{{ errors.department_id }}</p>
          </div>

          <div class="cc-group">
            <label for="cc-password" class="cc-label">Password</label>
            <div class="cc-pw-box">
              <input
                id="cc-password"
                v-model="form.password"
                class="cc-input cc-input-pw"
                :class="{ 'is-invalid': errors.password }"
                :aria-invalid="!!errors.password"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="new-password"
                minlength="8"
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
            <p v-if="errors.password" class="cc-error">{{ errors.password }}</p>
            <p v-else class="cc-hint">Use at least 8 characters.</p>
          </div>

          <div class="cc-group">
            <label for="cc-confirm" class="cc-label">Confirm password</label>
            <div class="cc-pw-box">
              <input
                id="cc-confirm"
                v-model="form.password_confirmation"
                class="cc-input cc-input-pw"
                :class="{ 'is-invalid': errors.password_confirmation }"
                :aria-invalid="!!errors.password_confirmation"
                :type="showConfirm ? 'text' : 'password'"
                autocomplete="new-password"
                maxlength="72"
                required
              />
              <button
                type="button"
                class="cc-eye-btn"
                :aria-label="showConfirm ? 'Hide password' : 'Show password'"
                @click="showConfirm = !showConfirm"
              >
                {{ showConfirm ? 'Hide' : 'Show' }}
              </button>
            </div>
            <p v-if="errors.password_confirmation" class="cc-error">
              {{ errors.password_confirmation }}
            </p>
          </div>

          <FormAlert :message="message" />

          <button type="submit" class="cc-submit" :disabled="busy">
            {{ busy ? 'Creating account…' : 'Create account →' }}
          </button>

          <p class="cc-footer-link">
            Already registered?
            <RouterLink class="cc-link" :to="{ name: 'sign-in' }">Sign in</RouterLink>
          </p>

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
  padding: 2.5rem 4.5%;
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
  padding: 1.9rem 2.1rem 1.7rem;
  box-shadow: 0 18px 42px rgba(15, 23, 42, 0.18);
  color: #111827;
  box-sizing: border-box;
  animation: ccCardEnter 0.85s cubic-bezier(0.22, 1, 0.36, 1) 0.2s both;
}

.cc-brand-head {
  display: flex;
  align-items: center;
  gap: 0.65rem;
  margin-bottom: 1.1rem;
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
  font-size: 1.6rem;
  font-weight: 700;
  color: #111827;
}

.cc-subcopy {
  margin: 0.35rem 0 1.1rem;
  font-size: 0.84rem;
  line-height: 1.45;
  color: #4b5563;
}

.cc-form {
  display: flex;
  flex-direction: column;
  gap: 0.78rem;
}

.cc-group {
  display: flex;
  flex-direction: column;
  gap: 0.28rem;
}

.cc-label {
  font-size: 0.78rem;
  font-weight: 600;
  color: #374151;
}

.cc-input {
  width: 100%;
  padding: 0.64rem 0.85rem;
  border-radius: 8px;
  border: 1px solid #d1d5db;
  background: #ffffff;
  color: #111827;
  font-size: 0.87rem;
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

.cc-input.is-invalid {
  border-color: #dc2626;
}

.cc-hint {
  margin: 0;
  font-size: 0.72rem;
  color: #6b7280;
}

.cc-error {
  margin: 0;
  font-size: 0.74rem;
  color: #dc2626;
  font-weight: 500;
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

.cc-submit {
  margin-top: 0.2rem;
  width: 100%;
  padding: 0.76rem 1rem;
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

.cc-footer-link {
  margin: 0.25rem 0 0;
  text-align: center;
  font-size: 0.8rem;
  color: #4b5563;
}

.cc-link {
  color: #2563eb;
  font-weight: 600;
  text-decoration: none;
}

.cc-link:hover {
  text-decoration: underline;
}

.cc-tls {
  margin: 0.1rem 0 0;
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
  .cc-input,
  .cc-eye-btn,
  .cc-submit {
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