<script setup>
import BaseButton from '../components/BaseButton.vue'
</script>

<template>
  <section class="cc-error-shell">
    <div class="panel cc-error-card max-w-xl">
      <span class="cc-error-pill cc-error-pill--forbidden">403 · Access Restricted</span>
      <h1 class="mt-3 text-2xl font-bold cc-error-title">You do not have access to this page</h1>
      <p class="mt-2 mb-5 text-muted cc-error-copy">
        Your account role cannot open it. Ask an administrator if you think this is wrong.
      </p>
      <BaseButton to="/">Go to the start page</BaseButton>
    </div>
  </section>
</template>

<style scoped>
.cc-error-shell {
  min-height: 100vh;
  display: grid;
  place-items: center;
  padding: 1.5rem;
  background:
    radial-gradient(circle at top left, rgba(20, 102, 110, 0.14), transparent 45%),
    radial-gradient(circle at bottom right, rgba(192, 102, 66, 0.14), transparent 45%), #f6f2eb;
}

.cc-error-card {
  width: 100%;
  padding: 2rem;
  border-radius: 1.25rem;
  background: rgba(255, 253, 249, 0.82);
  backdrop-filter: blur(14px);
  border: 1px solid rgba(214, 198, 174, 0.65);
  box-shadow: 0 18px 40px rgba(34, 42, 46, 0.08);
}

.cc-error-pill {
  display: inline-flex;
  align-items: center;
  padding: 0.3rem 0.75rem;
  border-radius: 999px;
  font-size: 0.78rem;
  font-weight: 600;
}

.cc-error-pill--forbidden {
  color: #a94f32;
  background: rgba(192, 102, 66, 0.14);
}

.cc-error-title {
  color: #222a2e;
}

.cc-error-copy {
  line-height: 1.6;
}
</style>
