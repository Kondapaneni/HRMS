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
  for (const file of scan('src')) {
    const content = readFileSync(file, 'utf8');
    assert.doesNotMatch(content, /dev_bypass_maintenance_session|onBypassSuccess|uploadToSupabaseWithProgress/, file);
    assert.doesNotMatch(content, /(?:from\s*['"][^'"]*\/supabase['"]|from\s*['"]@supabase\/supabase-js['"]|VITE_SUPABASE_ANON_KEY|\/storage\/v1\/object|\/rest\/v1\/)/, file);
  }
});
