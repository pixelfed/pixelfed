/* This Source Code Form is subject to the terms of the Mozilla Public
 * License, v. 2.0. If a copy of the MPL was not distributed with this
 * file, You can obtain one at http://mozilla.org/MPL/2.0/.
 *
 * Adapted from Firefox's toolkit/components/translations/content/translations-engine.worker.js */

importScripts('./bergamot-translator.js', './fzstd.js')

const CACHE = 'pixelfed-translation-models-v1'
const ALIGNMENTS = { model: 256, lex: 64, vocab: 64, srcvocab: 64, trgvocab: 64 }

let bergamot = null
let wasmHash = ''
let service = null
let models = []

const cacheKey = (hash) => `${self.location.origin}/__translation-models/${hash}`

function fail(code, message, cause) {
  const error = new Error(cause && cause.message ? `${message}: ${cause.message}` : message)
  error.code = code
  return error
}

async function sha256(data) {
  const digest = await crypto.subtle.digest('SHA-256', data)
  return Array.from(new Uint8Array(digest), (b) => b.toString(16).padStart(2, '0')).join('')
}

function requestFor(url) {
  const target = new URL(url, self.location.href)
  const own = target.origin === self.location.origin
  return {
    host: own ? target.host : 'mozilla',
    init: own
      ? { credentials: 'same-origin', headers: { Accept: 'application/zstd' } }
      : { credentials: 'omit', referrerPolicy: 'no-referrer' },
    href: target.href,
  }
}

async function download(url, onBytes) {
  const request = requestFor(url)
  const res = await fetch(request.href, request.init)
  if (!res.ok || !res.body) {
    throw new Error(`HTTP ${res.status}`)
  }
  const reader = res.body.getReader()
  const chunks = []
  let received = 0
  for (;;) {
    const { done, value } = await reader.read()
    if (done) {
      break
    }
    chunks.push(value)
    received += value.byteLength
    onBytes(value.byteLength, request.host)
  }
  const out = new Uint8Array(received)
  let offset = 0
  for (const chunk of chunks) {
    out.set(chunk, offset)
    offset += chunk.byteLength
  }
  return out
}

async function getFile(cache, file, progress, unkept) {
  const key = cacheKey(file.hash)
  let compressed = null
  let fresh = false
  const hit = await cache.match(key)
  if (hit) {
    compressed = new Uint8Array(await hit.arrayBuffer())
  }

  if (!compressed) {
    let lastError = null
    for (const url of file.urls) {
      let got = 0
      try {
        const bytes = await download(url, (n, host) => {
          got += n
          progress(n, host)
        })
        if ((await sha256(bytes)) !== file.hash) {
          throw new Error(`Checksum mismatch for ${file.name}`)
        }
        compressed = bytes
        break
      } catch (e) {
        lastError = e
        progress(-got)
      }
    }
    if (!compressed) {
      throw fail('download', `Couldn't download ${file.name}`, lastError)
    }
    fresh = true
    try {
      await cache.put(
        key,
        new Response(compressed, {
          headers: {
            'content-type': 'application/zstd',
            'content-length': String(compressed.byteLength),
            'x-file-name': file.name,
            'x-downloaded-at': new Date().toISOString(),
          },
        }),
      )
    } catch {
      unkept()
    }
  }

  const raw = fzstd.decompress(compressed, file.decompressedSize ? new Uint8Array(file.decompressedSize) : undefined)
  if (fresh && file.decompressedHash && (await sha256(raw)) !== file.decompressedHash) {
    await cache.delete(key)
    throw fail('download', `Checksum mismatch after unpacking ${file.name}`)
  }
  return raw
}

function initWasm(wasmBinary) {
  return new Promise((resolve, reject) => {
    const module = loadBergamot({
      INITIAL_MEMORY: 41_943_040,
      print: () => {},
      printErr: () => {},
      onAbort() {
        reject(fail('engine', 'The translation engine failed to start'))
      },
      onRuntimeInitialized: async () => {
        await Promise.resolve()
        resolve(module)
      },
      wasmBinary,
    })
  })
}

function textConfig(config) {
  const indent = '            '
  return `\n${Object.entries(config)
    .map(([k, v]) => `${indent}${k}: ${v}\n`)
    .join('')}${indent}`
}

function buildModel(pair, buffers) {
  const aligned = {}
  for (const [fileType, bytes] of Object.entries(buffers)) {
    const memory = new bergamot.AlignedMemory(bytes.byteLength, ALIGNMENTS[fileType] ?? 64)
    memory.getByteArrayView().set(bytes)
    aligned[fileType] = memory
  }
  const vocabs = new bergamot.AlignedMemoryList()
  if (aligned.vocab) {
    vocabs.push_back(aligned.vocab)
  } else if (aligned.srcvocab && aligned.trgvocab) {
    vocabs.push_back(aligned.srcvocab)
    vocabs.push_back(aligned.trgvocab)
  } else {
    throw fail('engine', 'The model has no vocabulary')
  }

  const config = textConfig({
    'beam-size': '1',
    normalize: '1.0',
    'word-penalty': '0',
    'max-length-break': '128',
    'mini-batch-words': '1024',
    workspace: '128',
    'max-length-factor': '2.0',
    'skip-cost': 'true',
    'cpu-threads': '0',
    quiet: 'true',
    'quiet-translation': 'true',
    'gemm-precision': pair.modelName.endsWith('intgemm8.bin') ? 'int8shiftAll' : 'int8shiftAlphaAll',
    alignment: 'soft',
  })
  return new bergamot.TranslationModel(pair.from, pair.to, config, aligned.model, aligned.lex ?? null, vocabs, null)
}

async function load(msg, post) {
  let cache
  try {
    cache = await caches.open(CACHE)
  } catch (e) {
    throw fail('storage', 'Cache Storage is unavailable', e)
  }

  const needEngine = !bergamot || wasmHash !== msg.wasm.hash
  const files = [...(needEngine ? [msg.wasm] : []), ...msg.route.flatMap((p) => p.files)]
  let total = 0
  for (const file of files) {
    if (!(await cache.match(cacheKey(file.hash)))) {
      total += file.size
    }
  }
  let loaded = 0
  const progress = (n, host) => {
    loaded += n
    if (total) {
      post({ type: 'progress', loaded: Math.max(0, loaded), total, host })
    }
  }

  const unkept = () => post({ type: 'unkept' })
  const wasm = needEngine ? await getFile(cache, msg.wasm, progress, unkept) : null
  const pairs = []
  for (const pair of msg.route) {
    const buffers = {}
    for (const file of pair.files) {
      buffers[file.fileType] = await getFile(cache, file, progress, unkept)
    }
    pairs.push([pair, buffers])
  }

  try {
    if (needEngine) {
      for (const model of models) {
        model.delete?.()
      }
      models = []
      bergamot = null
      bergamot = await initWasm(wasm.buffer)
      wasmHash = msg.wasm.hash
      service = new bergamot.BlockingService({ cacheSize: 0 })
    }
    for (const model of models) {
      model.delete?.()
    }
    models = pairs.map(([pair, buffers]) => buildModel(pair, buffers))
  } catch (e) {
    throw e && e.code ? e : fail('engine', 'The translation engine failed to start', e)
  }
  return true
}

function translate(texts) {
  if (!models.length) {
    throw fail('engine', 'No translation model is loaded')
  }
  const todo = texts.map((t, i) => [t, i]).filter(([t]) => t.trim())
  const out = texts.slice()
  if (!todo.length) {
    return out
  }
  const messages = new bergamot.VectorString()
  const options = new bergamot.VectorResponseOptions()
  let responses = null
  try {
    for (const [text] of todo) {
      messages.push_back(text)
      options.push_back({ qualityScores: false, alignment: false, html: false })
    }
    responses =
      models.length === 1
        ? service.translate(models[0], messages, options)
        : service.translateViaPivoting(models[0], models[1], messages, options)
    todo.forEach(([, i], n) => {
      out[i] = responses.get(n).getTranslatedText()
    })
    return out
  } finally {
    messages.delete()
    options.delete()
    responses?.delete?.()
  }
}

let queue = Promise.resolve()
self.onmessage = (event) => {
  const msg = event.data
  const post = (m) => self.postMessage({ id: msg.id, ...m })
  queue = queue.then(async () => {
    try {
      const result = msg.type === 'load' ? await load(msg, post) : translate(msg.texts)
      post({ type: 'done', result })
    } catch (err) {
      post({
        type: 'error',
        message: err && err.message ? err.message : String(err),
        code: (err && err.code) || (msg.type === 'translate' ? 'engine' : undefined),
      })
    }
  })
}
