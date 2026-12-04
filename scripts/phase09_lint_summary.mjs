import { readFileSync } from 'node:fs';
const files = JSON.parse(readFileSync(process.argv[2], 'utf8'));
const rules = {};
const affected = [];
let errors = 0, warnings = 0, fatal = 0;
for (const file of files) {
  errors += file.errorCount;
  warnings += file.warningCount;
  fatal += file.fatalErrorCount ?? 0;
  if (file.messages.length) {
    affected.push({ file: file.filePath.replace(/^.*\/frontend\//, ''), errors: file.errorCount, warnings: file.warningCount });
  }
  for (const message of file.messages) {
    const key = message.ruleId ?? 'parser';
    rules[key] ??= { errors: 0, warnings: 0 };
    rules[key][message.severity === 2 ? 'errors' : 'warnings']++;
  }
}
console.log(JSON.stringify({ phase09Lint: { files: files.length, affectedFiles: affected.length, errors, warnings, fatal, rules, affected: affected.sort((a,b) => b.errors-a.errors || b.warnings-a.warnings) } }));
