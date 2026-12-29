<script setup>
import BaseButton from '../components/BaseButton.vue'
</script>

<template>
  <section class="panel max-w-xl">
    <h1 class="text-2xl font-bold">You do not have access to this page</h1>
    <p class="mt-2 mb-5 text-muted">
      Your account role cannot open it. Ask an administrator if you think this is wrong.
    </p>
    <BaseButton to="/">Go to the start page</BaseButton>
  </section>
</template>
