import { computed, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'

const STORAGE_KEY = 'pf:tags-nsfw'
const PARAM = 'nsfw'

function read(): boolean {
  try {
    return localStorage.getItem(STORAGE_KEY) === 'on'
  } catch {
    return false
  }
}

const stored = ref(read())

export function useTagNsfw() {
  const route = useRoute()
  const router = useRouter()

  const show = computed(() => {
    const param = route.query[PARAM]
    if (param === '1') {
      return true
    }
    if (param === '0') {
      return false
    }
    return stored.value
  })

  function withParam(on: boolean) {
    const query = { ...route.query }
    if (on) {
      query[PARAM] = '1'
    } else {
      delete query[PARAM]
    }
    return query
  }

  function setShow(on: boolean) {
    stored.value = on
    try {
      if (on) {
        localStorage.setItem(STORAGE_KEY, 'on')
      } else {
        localStorage.removeItem(STORAGE_KEY)
      }
    } catch {}
    void router.replace({ query: withParam(on) })
  }

  function syncParam() {
    if (stored.value && route.query[PARAM] === undefined) {
      void router.replace({ query: withParam(true) })
    }
  }

  return { show, setShow, syncParam }
}
