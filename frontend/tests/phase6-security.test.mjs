import {test} from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
function walk(p) { return fs.readdirSync(p,{withFileTypes:true}).flatMap(e=>e.isDirectory()?walk(path.join(p,e.name)):[path.join(p,e.name)]); }
test('no browser-stored access token; persistence is confined to the verified session provider',()=>{
  for(const p of walk('src').filter(p=>/\.(jsx?|tsx?)$/.test(p))) {
    const s=fs.readFileSync(p,'utf8');
    assert.doesNotMatch(s,/(?:localStorage|sessionStorage)\.(?:setItem|getItem)\(\s*['"]token['"]/,p);
    if (!p.endsWith('contexts/AuthProvider.jsx') && !p.endsWith('api/queryPersistence.js')) {
      assert.doesNotMatch(s,/PersistQueryClientProvider|createSyncStoragePersister/,p);
    }
    assert.doesNotMatch(s,/sessionStorage\.(?:getItem|setItem)\(\s*['"]current_(?:loan|sale)_(?:lead|member)['"]/,p);
  }
});
