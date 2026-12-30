<script setup>
import { revision } from './live'
import { computed, onMounted, ref, watch, onUnmounted } from 'vue'
import { api, useSession } from './session'
const props = defineProps({ issue: { type: Object, required: true } })
const emit = defineEmits(['updated', 'unavailable'])
const role = useSession().user.role
const base = '/api/v1/issues/' + props.issue.id
const actions = {
  submitted: ['acknowledged', 'Acknowledge report'],
  acknowledged: ['assigned', 'Assign technician'],
  assigned: ['in_progress', 'Start repair'],
  in_progress: ['resolved', 'Mark resolved'],
  resolved: ['closed', 'Close report'],
}
const action = computed(() => actions[props.issue.status])
const allowed = computed(
  () =>
    action.value &&
    (role === 'admin' ||
      (role === 'staff' && ['assigned', 'in_progress'].includes(props.issue.status))),
)
const directory = ref({ departments: [], staff: [] }),
  department = ref(''),
  staff = ref(''),
  note = ref('')
const technicians = computed(() =>
  directory.value.staff.filter((person) => person.department_id === department.value),
)
const busy = ref(false),
  error = ref(''),
  comments = ref(null),
  body = ref(''),
  internal = ref(false)
function message(e) {
  return e.response?.data?.message || 'Could not connect. Please try again.'
}
async function load(page = 1) {
  comments.value = null
  const result = await api.get(base + '/comments', { params: { page } })
  comments.value = result.data
}
// A live read may finish after a newer local action has already finished.
let actionVersion = 0
async function run(fn) {
  if (busy.value) return
  actionVersion++
  busy.value = true
  error.value = ''
  try {
    await fn()
  } catch (e) {
    error.value = message(e)
  } finally {
    busy.value = false
  }
}
onMounted(() =>
  run(async () => {
    await load()
    if (role === 'admin') directory.value = (await api.get('/api/v1/directory')).data
  }),
)
let active = true,
  refreshing = false
onUnmounted(() => {
  active = false
})
const pending = ref(false)
watch(revision, () => {
  pending.value = true
  refresh()
})
watch(busy, (value) => {
  if (!value) refresh()
})
async function refresh() {
  if (!active || !pending.value || busy.value || refreshing) return
  const version = actionVersion
  refreshing = true
  pending.value = false
  try {
    const [detail, thread] = await Promise.all([
      api.get(base),
      api.get(base + '/comments', { params: { page: comments.value?.current_page || 1 } }),
    ])
    if (!active) return
    if (version !== actionVersion) {
      pending.value = true
      return
    }
    emit('updated', detail.data.data)
    comments.value = thread.data
  } catch (e) {
    if (!active) return
    if (version !== actionVersion) {
      pending.value = true
      return
    }
    if ([403, 404].includes(e.response?.status)) emit('unavailable')
    else error.value = 'Live refresh failed. Reload this report.'
  } finally {
    refreshing = false
    if (pending.value) refresh()
  }
}
async function toggle() {
  await run(async () => {
    const r = await api.put(base + '/follow', { following: !props.issue.following })
    emit('updated', r.data)
  })
}
function transition() {
  run(async () => {
    const data = { status: action.value[0], note: note.value }
    if (data.status === 'assigned')
      Object.assign(data, { department_id: department.value, assigned_to: staff.value })
    const result = await api.patch(base + '/status', data)
    note.value = ''
    emit('updated', result.data.data)
  })
}
const reply = ref(null),
  editor = ref(null)
const thread = computed(() => {
  const rows = comments.value?.data || []
  const ids = new Set(rows.map((c) => c.id))
  const byParent = new Map()
  for (const c of rows) {
    const parent = ids.has(c.parent_id) ? c.parent_id : null
    if (!byParent.has(parent)) byParent.set(parent, [])
    byParent.get(parent).push(c)
  }
  const ordered = []
  function visit(parent, depth) {
    for (const item of byParent.get(parent) || []) {
      ordered.push({ ...item, depth })
      visit(item.id, depth + 1)
    }
  }
  visit(null, 0)
  return ordered
})
function beginReply(item) {
  if (body.value && !!item.is_internal !== internal.value) {
    error.value = 'Clear your draft before changing the audience.'
    return
  }
  reply.value = item
  internal.value = !!item.is_internal
  editor.value?.focus()
}
function post() {
  run(async () => {
    await api.post(base + '/comments', {
      body: body.value,
      is_internal: internal.value,
      parent_id: reply.value?.id,
    })
    body.value = ''
    internal.value = false
    reply.value = null
    await load()
  })
}
function remove(id) {
  if (window.confirm('Remove this comment permanently?'))
    run(async () => {
      await api.delete(base + '/comments/' + id)
      if (reply.value?.id === id) reply.value = null
      await load()
    })
}
</script>
<template>
  <section class="border-top py-3" :aria-busy="busy">
    <div class="mb-3">
      <button
        class="btn btn-sm btn-outline-success"
        :disabled="busy"
        :aria-pressed="!!issue.following"
        @click="toggle"
      >
        {{ issue.following ? 'Unfollow report' : 'Follow report' }}
      </button>
      <small class="ms-2 text-secondary">Follow for comment notifications.</small>
    </div>
    <p v-if="issue.technician">
      <strong>Assigned to</strong> {{ issue.technician }} · {{ issue.department }}
    </p>
    <p v-if="busy" role="status" class="small text-secondary">Updating report…</p>
    <p v-if="error" class="alert alert-danger" role="alert">{{ error }}</p>
    <form v-if="allowed" class="bg-light rounded p-3 mb-4" @submit.prevent="transition">
      <h2 class="fs-5">Repair progress</h2>
      <fieldset :disabled="busy">
        <template v-if="action[0] === 'assigned'">
          <label
            >Department<select
              v-model="department"
              class="form-select"
              required
              @change="staff = ''"
            >
              <option value="" disabled>Choose a department</option>
              <option v-for="d in directory.departments" :key="d.id" :value="d.id">
                {{ d.name }}
              </option>
            </select></label
          >
          <label
            >Technician<select v-model="staff" class="form-select" required>
              <option value="" disabled>Choose a technician</option>
              <option v-for="t in technicians" :key="t.id" :value="t.id">{{ t.name }}</option>
            </select></label
          >
          <p v-if="department && !technicians.length">No active technicians in this department.</p>
        </template>
        <label
          >Internal status note (optional)<input
            v-model.trim="note"
            class="form-control"
            maxlength="1000"
        /></label>
        <button class="btn btn-success">{{ action[1] }}</button>
      </fieldset>
    </form>
    <div class="d-flex justify-content-between align-items-center">
      <h2 class="fs-5">Conversation</h2>
      <button class="btn btn-link" :disabled="busy" @click="run(() => load())">
        Refresh comments
      </button>
    </div>
    <form @submit.prevent="post">
      <fieldset :disabled="busy">
        <div v-if="reply" class="border-start border-success ps-2 mb-2">
          <strong>Replying to {{ reply.author.name }}</strong>
          <p class="text-truncate mb-0">{{ reply.body }}</p>
          <button type="button" class="btn btn-sm btn-link" @click="reply = null">
            Cancel reply
          </button>
        </div>
        <label
          >{{ internal ? 'Internal note' : 'Public comment'
          }}<textarea
            ref="editor"
            v-model.trim="body"
            class="form-control"
            maxlength="3000"
            required
          ></textarea>
        </label>
        <label v-if="role !== 'student'"
          ><input v-model="internal" :disabled="!!reply" type="checkbox" /> Internal only · hidden
          from students</label
        >
        <button class="btn btn-outline-success" :disabled="!body">
          {{ reply ? 'Send reply' : internal ? 'Add internal note' : 'Post comment' }}
        </button>
      </fieldset>
    </form>
    <div v-if="comments" class="mt-3" aria-live="polite">
      <p v-if="!comments.data.length">No comments yet.</p>
      <article
        v-for="c in thread"
        :style="{ marginLeft: Math.min(c.depth, 3) * 0.9 + 'rem' }"
        :key="c.id"
        class="rounded p-3 mb-2 text-break"
        :class="c.is_internal ? 'bg-warning-subtle' : 'bg-light'"
      >
        <blockquote
          v-if="c.parent"
          class="border-start border-success ps-2 small text-secondary mb-2"
        >
          In reply to {{ c.parent.author.name }} · {{ c.parent.body.slice(0, 100)
          }}{{ c.parent.body.length > 100 ? '…' : '' }}
        </blockquote>
        <strong>{{ c.author.name }}</strong> · {{ c.author.role }}
        <span v-if="c.is_internal" class="badge text-bg-warning">Internal</span>
        <time class="d-block small text-secondary" :datetime="c.created_at">{{
          new Date(c.created_at).toLocaleString('en-GB')
        }}</time>
        <p class="mb-0 mt-2" style="white-space: pre-wrap">{{ c.body }}</p>
        <button class="btn btn-sm btn-link mt-2" :disabled="busy" @click="beginReply(c)">
          Reply
        </button>
        <button
          v-if="role === 'admin'"
          class="btn btn-sm btn-outline-danger mt-2"
          :disabled="busy"
          @click="remove(c.id)"
        >
          Remove comment
        </button>
      </article>
      <nav
        v-if="comments.last_page > 1"
        aria-label="Comment pages"
        class="d-flex justify-content-between"
      >
        <button
          :disabled="busy || comments.current_page === 1"
          class="btn btn-link"
          @click="run(() => load(comments.current_page - 1))"
        >
          Newer
        </button>
        <button
          :disabled="busy || comments.current_page === comments.last_page"
          class="btn btn-link"
          @click="run(() => load(comments.current_page + 1))"
        >
          Older
        </button>
      </nav>
    </div>
  </section>
</template>
