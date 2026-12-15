import { defineStore } from 'pinia'
import { ref } from 'vue'
import { unhandledRequest } from '@/utils/requestError'

type Notice = NonNullable<ReturnType<typeof unhandledRequest>>
  | { title: 'importResult'; created: number; rejected: number }

export const useFeedbackStore = defineStore('feedback', () => {
  const notices = ref<(Notice & { id: number })[]>([])
  let nextId = 0

  function dismiss(id: number) {
    notices.value = notices.value.filter(item => item.id !== id)
  }

  function show(notice: Notice) {
    notices.value = notices.value.filter(item => item.title !== notice.title).slice(-2)
    notices.value.push({ ...notice, id: ++nextId })
  }

  function handle(error: unknown) {
    const notice = unhandledRequest(error)
    if (notice) show(notice)
    // null is an intentionally silent request. Leave unrelated errors alone.
    return notice !== undefined
  }

  return { notices, show, dismiss, handle }
})
