import { reactive } from 'vue'
import { fetchMediaCamera, setMediaCameraHidden, updateMediaCamera } from '@/api/media'
import type { CameraDetails } from '@/types/pixelfed'
import { cameraPatch, toCameraForm, type CameraForm } from '@/utils/camera'

export interface CameraEntry {
  source: CameraDetails | null
  hidden: boolean
  form: CameraForm
  initial: CameraForm
}

function same(a: CameraForm, b: CameraForm): boolean {
  return JSON.stringify(a) === JSON.stringify(b)
}

export function createCameraEditor() {
  const entries = reactive<Record<string, CameraEntry>>({})

  function changed(id: string): boolean {
    const entry = entries[id]
    return !!entry && !same(entry.form, entry.initial)
  }

  function fromFile(id: string): boolean {
    const entry = entries[id]
    return !!entry?.source && same(entry.form, toCameraForm(entry.source))
  }

  async function load(ids: string[]): Promise<void> {
    const wanted = ids.filter(Boolean)
    if (!wanted.length) {
      return
    }

    const result = await fetchMediaCamera(wanted).catch(() => null)
    for (const item of result?.data ?? []) {
      if (entries[item.id] && changed(item.id)) {
        continue
      }
      const form = toCameraForm(item.camera)
      entries[item.id] = { source: item.source, hidden: item.hidden, form, initial: { ...form } }
    }
  }

  function seed(id: string, source: CameraDetails | null) {
    if (entries[id]) {
      return
    }
    const form = toCameraForm(source)
    entries[id] = { source, hidden: false, form, initial: { ...form } }
  }

  function drop(id: string) {
    delete entries[id]
  }

  function reset(id: string) {
    const entry = entries[id]
    if (entry) {
      entry.form = toCameraForm(entry.source)
    }
  }

  async function save(
    ids: string[],
    hidden: boolean | null,
    keyOf: (id: string) => string = (id) => id,
  ): Promise<void> {
    for (const id of ids) {
      const key = keyOf(id)
      const entry = entries[key]
      if (!entry || !changed(key)) {
        continue
      }
      const patch = entry.source && fromFile(key) ? { reset: true } : cameraPatch(entry.form, entry.initial)
      if (Object.keys(patch).length) {
        await updateMediaCamera(id, patch)
      }
    }

    if (hidden !== null && ids.length) {
      await setMediaCameraHidden(ids, hidden)
    }
  }

  function clear() {
    for (const id of Object.keys(entries)) {
      delete entries[id]
    }
  }

  return { entries, changed, fromFile, load, seed, drop, reset, save, clear }
}

export type CameraEditor = ReturnType<typeof createCameraEditor>
