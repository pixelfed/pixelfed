import { readdirSync, readFileSync } from 'node:fs'
import { join, relative, resolve } from 'node:path'
import { runnerImport } from 'vite'

const root = resolve('resources/js')

function* vueFiles(dir) {
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    if (entry.name === 'node_modules' || entry.name === '__tests__') continue
    const path = join(dir, entry.name)
    if (entry.isDirectory()) yield* vueFiles(path)
    else if (entry.name.endsWith('.vue')) yield path
  }
}

const files = {}
for (const path of vueFiles(root)) {
  files[relative(root, path)] = readFileSync(path, 'utf8')
}

const { module } = await runnerImport(resolve('resources/js/i18n/tools/commonCandidates.ts'))
const candidates = module.commonCandidates(files)

if (candidates.length === 0) {
  console.log('No common candidates found.')
}
for (const { text, folders, count } of candidates) {
  console.log(`${JSON.stringify(text)}  uses=${count}  folders=${folders.length}`)
  for (const folder of folders) console.log(`    ${folder}`)
}
