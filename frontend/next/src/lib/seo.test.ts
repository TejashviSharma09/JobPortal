import { test } from 'node:test'
import assert from 'node:assert/strict'
import { canonicalOrigin, publicMetadata, safeJsonLd } from './seo'
test('indexing requires explicit opt in and HTTPS',()=>{
 process.env.NEXT_APP_ORIGIN='https://next.example.test'
 delete process.env.NEXT_CANONICAL_PUBLIC
 assert.equal(canonicalOrigin(),null)
 assert.deepEqual(publicMetadata('/jobs','Jobs').robots,{index:false,follow:false})
 process.env.NEXT_CANONICAL_PUBLIC='1'
 assert.equal(canonicalOrigin(),'https://next.example.test')
 assert.equal(publicMetadata('/jobs','Jobs',undefined,false).alternates?.canonical,'https://next.example.test/jobs')
 process.env.NEXT_APP_ORIGIN='http://localhost:3000'
 assert.equal(canonicalOrigin(),null)
 assert.equal(safeJsonLd({text:'</script>'}).includes('<'),false)
})
