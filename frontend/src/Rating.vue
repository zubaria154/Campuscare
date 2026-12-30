<script setup>
import { ref } from 'vue'
import { api, useSession } from './session'
defineOptions({ name: 'RepairRating' })
const props = defineProps({ issue: { type: Object, required: true } })
const emit = defineEmits(['rated'])
const role = useSession().user.role
const rating = ref(null),
  comment = ref(''),
  busy = ref(false),
  error = ref('')
async function send() {
  if (!rating.value || busy.value) return
  busy.value = true
  error.value = ''
  try {
    const response = await api.post('/api/v1/issues/' + props.issue.id + '/feedback', {
      rating: rating.value,
      comment: comment.value,
    })
    emit('rated', response.data.data)
  } catch (e) {
    error.value =
      e.response?.data?.message || 'Could not submit feedback. Reload to check before retrying.'
  } finally {
    busy.value = false
  }
}
</script>
<template>
  <section
    v-if="['resolved', 'closed'].includes(issue.status) && (issue.review || role === 'student')"
    class="p-3 my-3 rounded border"
  >
    <h2 class="fs-5">{{ role === 'student' ? 'Your feedback' : 'Student feedback' }}</h2>
    <div v-if="issue.review" role="status">
      <strong>{{ issue.review.rating }} out of 5</strong>
      <p v-if="issue.review.comment" class="text-break mb-0">{{ issue.review.comment }}</p>
    </div>
    <form v-else @submit.prevent="send">
      <fieldset :disabled="busy">
        <legend class="fs-6">How satisfied are you with this repair?</legend>
        <div class="d-flex gap-1 mb-3">
          <label v-for="n in 5" :key="n" class="mb-0">
            <input
              v-model="rating"
              class="btn-check"
              type="radio"
              name="rating"
              :value="n"
              :aria-label="n + ' stars'"
              required
            />
            <span class="btn btn-sm" :class="n <= rating ? 'btn-success' : 'btn-outline-success'"
              >{{ n }} ★</span
            >
          </label>
        </div>
        <label
          >Comment (optional)<textarea
            v-model.trim="comment"
            class="form-control"
            rows="2"
            maxlength="1000"
          ></textarea>
        </label>
        <p class="small">
          You can submit once. Your review is visible to the assigned technician and administrators.
        </p>
        <p v-if="error" role="alert">{{ error }}</p>
        <button :disabled="!rating" class="btn btn-success">Submit feedback</button>
      </fieldset>
    </form>
  </section>
</template>
<style scoped>
input:focus-visible + span {
  outline: 3px solid #b90010;
  outline-offset: 2px;
}
</style>
