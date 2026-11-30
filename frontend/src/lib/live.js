import { liveQuery } from 'dexie'
import { onScopeDispose, ref, shallowRef, watch, isRef } from 'vue'

/**
 * Reactive IndexedDB query. Re-runs when the underlying tables change (local
 * edit or sync) and when any reactive dependency passed in `deps` changes.
 */
export function useLive(querier, deps = [], initial = []) {
  const value = shallowRef(initial)
  const loading = ref(true)
  let sub

  const run = () => {
    sub?.unsubscribe()
    sub = liveQuery(querier).subscribe({
      next: (v) => { value.value = v; loading.value = false },
      error: (e) => { console.error(e); loading.value = false },
    })
  }
  run()
  if (deps.length) watch(deps.map((d) => (isRef(d) || typeof d === 'function' ? d : () => d)), run, { deep: true })
  onScopeDispose(() => sub?.unsubscribe())
  value.loading = loading
  return value
}
