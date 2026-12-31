import { defineStore } from 'pinia'
import { reactive, ref } from 'vue'
import { emptyReport } from '../utils/reportForm'

/** Keeps an unfinished report while the student visits another page or signs in again. */
export const useReportDraftStore = defineStore('reportDraft', () => {
  const form = reactive(emptyReport())
  const photo = ref(null)
  const priorityChosen = ref(false)
  let owner = null

  function setPhoto(blob, name = '') {
    if (photo.value) URL.revokeObjectURL(photo.value.preview)
    photo.value = blob ? { blob, name, preview: URL.createObjectURL(blob) } : null
  }

  function reset() {
    Object.assign(form, emptyReport())
    setPhoto(null)
    priorityChosen.value = false
  }

  /** Starts fresh when a different account opens the form. */
  function claim(userId) {
    if (owner !== null && owner !== userId) reset()
    owner = userId
  }

  /** Uses the default priority of the category until the student picks one. */
  function applyCategory(category) {
    if (category && !priorityChosen.value) form.priority = category.default_priority
  }

  return { form, photo, priorityChosen, setPhoto, reset, claim, applyCategory }
})
