import { eld } from 'eld/large'
declare const self: DedicatedWorkerGlobalScope

interface DetectRequest {
  id: number
  text: string
}

self.addEventListener('message', (event: MessageEvent<DetectRequest>) => {
  const { id, text } = event.data
  let language = ''
  let reliable = false
  try {
    const result = eld.detect(text)
    language = result.language
    reliable = result.isReliable()
  } catch {
    language = ''
  }
  self.postMessage({ id, language, reliable })
})
