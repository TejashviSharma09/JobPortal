import { readFileSync, writeFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'

const verify = process.argv.includes('--check')
for (const file of ['schema.ts','contracts.ts']) {
 const source = readFileSync(new URL(file, import.meta.url))
 for (const app of ['next','react']) {
  const target=fileURLToPath(new URL('../'+app+'/src/lib/api/'+file, import.meta.url))
  if(verify) {
   if(!source.equals(readFileSync(target))) throw new Error('Contract snapshot mismatch: '+app+'/'+file)
  } else writeFileSync(target,source)
 }
}
