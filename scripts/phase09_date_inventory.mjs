// Inventory locale formatting and other date operations for safe migration.
import { readdirSync, readFileSync, writeFileSync } from 'node:fs';
import { join, relative } from 'node:path';
const root='frontend/src';
const records=[];
function walk(dir) {
  for(const entry of readdirSync(dir,{withFileTypes:true})) {
    const path=join(dir,entry.name);
    if(entry.isDirectory()) {walk(path);continue;}
    if(!/\.(?:js|jsx|mjs)$/.test(path))continue;
    for(const [index,line] of readFileSync(path,'utf8').split('\n').entries()) {
      if(/\.toLocale(?:Date|Time)?String\s*\(|Date\.prototype\.|\.toISOString\s*\(|\.(?:getFullYear|getMonth|getDate|setHours)\s*\(/.test(line))records.push({file:relative('.',path),line:index+1,code:line.trim()});
    }
  }
}
walk(root);
const forbidden = records.filter(r=>/Date\.prototype\./.test(r.code));
const directDateFormats = records.filter(r=>r.file!=='frontend/src/utils/calendarDates.js' && /\.toLocale(?:Date|Time)String\s*\(|(?:new Date\([^\n]*?\)|\b(?:date|calendarDate|today|currentTime))\.toLocaleString\s*\(/.test(r.code));

writeFileSync(process.argv[2],JSON.stringify(records,null,2)+'\n');
console.log(JSON.stringify({phase09DateInventory:records.length,files:new Set(records.map(x=>x.file)).size}));

if(forbidden.length || directDateFormats.length){
  console.error(JSON.stringify({phase09DateViolations:[...forbidden,...directDateFormats]},null,2));
  process.exitCode=1;
}
