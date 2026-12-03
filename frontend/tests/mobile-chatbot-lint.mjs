import { execFileSync } from 'node:child_process';
import { ESLint } from 'eslint';
const eslint=new ESLint();
for(const path of ['src/components/AppShell.jsx','src/components/EmployeeLayout.jsx']){
  const baseline=execFileSync('git',['show','9aac162d213d70b17239ebe8f3042fccbd05d019:frontend/'+path],{encoding:'utf8'});
  const [before]=await eslint.lintText(baseline,{filePath:path});
  const [after]=await eslint.lintFiles([path]);
  const key=m=>JSON.stringify([m.ruleId,m.message.split(/\n\s*\d+\s*\|/)[0].trim(),m.severity]);
  const counts=new Map();
  for(const m of before.messages)counts.set(key(m),(counts.get(key(m))||0)+1);
  const added=after.messages.filter(m=>{const k=key(m),n=counts.get(k)||0;if(n){counts.set(k,n-1);return false;}return true;});
  console.log(JSON.stringify({path,before:before.messages.length,after:after.messages.length,newDiagnostics:added}));
  if(added.length)process.exitCode=1;
}
