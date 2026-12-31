<script setup>
import BaseButton from '../components/BaseButton.vue'
</script>

<template>
  <section class="panel max-w-xl">
    <h1 class="text-2xl font-bold">Page not found</h1>
    <p class="mt-2 mb-5 text-muted">
      This address does not match a CampusCare page. Check the link and try again.
    </p>
    <BaseButton to="/">Go to the start page</BaseButton>
  </section>
</template>
