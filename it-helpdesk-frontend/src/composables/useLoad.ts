import { isAxiosError, isCancel } from 'axios'
import { onScopeDispose, ref } from 'vue'
import { failureReason, type FailureReason } from '@/utils/requestError'

// Only the latest request can change the displayed data, error or spinner.
// A slow previous search must not overwrite the result of a retry.
export function useLoad<Args extends unknown[], T>(
  request: (...args: Args) => Promise<T>,
  apply: (result: T) => void,
) {
  const loading = ref(false)
  const loadError = ref<FailureReason>()
  let sequence = 0
  let disposed = false
  onScopeDispose(() => {
    disposed = true
    sequence++
  })

  async function load(...args: Args) {
    if (disposed) return
    const current = ++sequence
    loading.value = true
    loadError.value = undefined
    try {
      const result = await request(...args)
      if (current === sequence) apply(result)
    } catch (error) {
      if (!isAxiosError(error)) throw error
      if (current === sequence && !isCancel(error) && error.response?.status !== 401) {
        loadError.value = failureReason(error)
      }
    } finally {
      if (current === sequence) loading.value = false
    }
  }

  return { loading, loadError, load }
}
