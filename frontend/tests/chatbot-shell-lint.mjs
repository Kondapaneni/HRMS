// Fail on new AppShell diagnostics, without fixing unrelated pre-existing lint.
import { execFileSync } from 'node:child_process';
import { ESLint } from 'eslint';
const path = 'src/components/AppShell.jsx';
const eslint = new ESLint();
const baseline = execFileSync('git',['show','9aac162d213d70b17239ebe8f3042fccbd05d019:frontend/'+path],{encoding:'utf8'});
const [before] = await eslint.lintText(baseline,{filePath:path});
const [after] = await eslint.lintFiles([path]);
// React compiler diagnostics embed numbered source frames; those change when nearby code moves.
const key=m=>JSON.stringify([m.ruleId,m.message.split(/\n\s*\d+\s*\|/)[0].trim(),m.severity]);
const counts=new Map();
for(const m of before.messages) counts.set(key(m),(counts.get(key(m))||0)+1);
const newMessages=after.messages.filter(m=>{const k=key(m),n=counts.get(k)||0;if(n){counts.set(k,n-1);return false;}return true;});
console.log(JSON.stringify({baseline:before.messages.length,current:after.messages.length,newDiagnostics:newMessages}));
if(newMessages.length) process.exitCode=1;
