// Run against a built, isolated checkout. Never contact production.
import { readFileSync, readdirSync, statSync, writeFileSync, mkdirSync, existsSync } from 'node:fs';
import { join, relative, resolve } from 'node:path';
import { gzipSync } from 'node:zlib';
import { execFileSync } from 'node:child_process';
import assert from 'node:assert/strict';
const root=resolve(process.argv[2]||'.');
const output=resolve(process.argv[3]||'phase08-source-build.json');
const front=join(root,'frontend');
const dist=join(front,'dist');
function walk(dir){
  return readdirSync(dir,{withFileTypes:true}).flatMap(e=>{
    const p=join(dir,e.name);return e.isDirectory()?walk(p):[p];
  });
}
function sizes(paths){
  let raw=0,gzip=0;
  for(const path of paths){const b=readFileSync(path);raw+=b.length;gzip+=gzipSync(b,{level:9}).length;}
  return {files:paths.length,rawBytes:raw,gzipBytes:gzip};
}
const manifest=JSON.parse(readFileSync(join(dist,'.vite','manifest.json'),'utf8'));
const entries=Object.keys(manifest).filter(k=>manifest[k].isEntry);
assert(entries.length>0,'No Vite entry');
const seen=new Set(), initial=new Set();
function add(key){
  if(seen.has(key))return;seen.add(key);
  const chunk=manifest[key];assert(chunk,'Missing manifest entry '+key);
  initial.add(chunk.file);
  for(const dep of chunk.imports||[])add(dep);
}
for(const key of entries)add(key);
const files=walk(join(dist,'assets'));
const app=readFileSync(join(front,'src/App.jsx'),'utf8');
const policyPath=join(front,'src/api/queryClient.js');
const policy=existsSync(policyPath)?readFileSync(policyPath,'utf8'):app;
const authProviderPath=join(front,'src/contexts/AuthProvider.jsx');
const auth=readFileSync(existsSync(authProviderPath)?authProviderPath:join(front,'src/contexts/AuthContext.jsx'),'utf8');
const layout=readFileSync(join(front,'src/components/AdminLayout.jsx'),'utf8');
const backend=walk(join(root,'backend/public')).concat(walk(join(root,'backend/src'))).filter(x=>x.endsWith('.php'));
const wildcardSites=[];
const runtimeDdlCandidates=[];
for(const file of backend){
  const lines=readFileSync(file,'utf8').split('\n');
  for(let i=0;i<lines.length;i++){
    if(/\bSELECT\s+(?:DISTINCT\s+)?(?:[a-z_][a-z0-9_]*\.)?\*/i.test(lines[i]))wildcardSites.push({file:relative(root,file),line:i+1});
    if(/\b(?:ALTER\s+TABLE|CREATE\s+TABLE|CREATE\s+INDEX|DROP\s+TABLE)\b/i.test(lines[i]))runtimeDdlCandidates.push({file:relative(root,file),line:i+1});
  }
}
const result={
  commit:execFileSync('git',['-C',root,'rev-parse','HEAD'],{encoding:'utf8'}).trim(),
  buildVersion:JSON.parse(readFileSync(join(dist,'version.json'),'utf8')),
  entryScripts:entries.map(k=>manifest[k].file).filter(f=>f.endsWith('.js')),
  node:process.version,
  initialJavaScript:sizes([...initial].filter(f=>f.endsWith('.js')).map(f=>join(dist,f))),
  totalJavaScript:sizes(files.filter(f=>f.endsWith('.js'))),
  totalCss:sizes(files.filter(f=>f.endsWith('.css'))),
  logoBytes:statSync(join(dist,'logo.png')).size,
  eagerPageImports:(app.match(/^import\s+\w+\s+from\s+['"]\.\/pages\//gm)||[]).length,
  lazyImports:(app.match(/\bReact\.lazy\s*\(/g)||[]).length,
  refetchOnMount:policy.match(/refetchOnMount:\s*([^,\n]+)/)?.[1].trim()||null,
  profileCacheOptIn:policy.includes("setQueryDefaults(['employee', 'profile']"),
  authMinimumDelayMs:Number(auth.match(/const\s+minDelay\s*=\s*(\d+)/)?.[1]||0),
  adminPollingMs:Number(layout.match(/refetchInterval:\s*(\d+)/)?.[1]||0),
  wildcardCount:wildcardSites.length,wildcardSites,runtimeDdlCandidates,
  notes:['Static wildcard/DDL candidates are line-pattern matches, not proof of executed SQL.','Gzip level 9 is applied consistently across both builds. Initial JS includes the complete static import graph, not dynamically loaded route code.']
};
mkdirSync(resolve(output,'..'),{recursive:true});
writeFileSync(output,JSON.stringify(result,null,2)+'\n');
console.log(JSON.stringify(result));
