import { defineStore } from 'pinia'
import { ref } from 'vue'
import { api } from '../api/client'

export const useCategoryStore = defineStore('categories', () => {
  const items = ref([])

  async function load() {
    if (!items.value.length) items.value = (await api.get('/categories')).data
  }

  const find = (id) => items.value.find((item) => item.id === id)

  return { items, load, find }
})
