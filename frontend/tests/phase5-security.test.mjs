import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';

function scan(directory) {
  return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const path = join(directory, entry.name);
    return entry.isDirectory() ? scan(path) : /\.[cm]?[jt]sx?$/.test(entry.name) ? [path] : [];
  });
}

test('no direct browser Supabase data or storage access and no maintenance bypass', () => {
  const violations = [];
  for (const file of scan('src')) {
    const content = readFileSync(file, 'utf8');
    if (/dev_bypass_maintenance_session|onBypassSuccess|uploadToSupabaseWithProgress/.test(content)) violations.push(`${file}: retired maintenance or upload path`);
    if (/(?:from\s*['"][^'"]*\/supabase['"]|from\s*['"]@supabase\/supabase-js['"]|VITE_SUPABASE_ANON_KEY|\/storage\/v1\/object|\/rest\/v1\/)/.test(content)) violations.push(`${file}: direct browser Supabase access`);
  }
  assert.deepEqual(violations, []);
});
