import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';

const read = path => readFileSync(new URL('../' + path, import.meta.url));
const manifest = JSON.parse(read('public/manifest.json'));
const html = read('index.html').toString();
function pngDimensions(buffer) {
  assert.equal(buffer.subarray(0, 8).toString('hex'), '89504e470d0a1a0a');
  assert.equal(buffer.subarray(12, 16).toString(), 'IHDR');
  return [buffer.readUInt32BE(16), buffer.readUInt32BE(20)];
}
test('installed PWA uses existing KaryaHR icon assets without changing identity', () => {
  assert.equal(manifest.name, 'KaryaHR');
  assert.equal(manifest.start_url, '/');
  assert.equal(manifest.scope, '/');
  assert.equal(manifest.display, 'standalone');
  for (const size of [192, 512]) {
    const icon = manifest.icons.find(icon => icon.sizes === size + 'x' + size);
    assert.ok(icon);
    assert.equal(icon.type, 'image/png');
    const url = new URL(icon.src, 'https://example.invalid');
    assert.equal(url.pathname, '/pwa-' + size + 'x' + size + '.png');
    assert.equal(url.searchParams.get('v'), '4123b1a');
    assert.deepEqual(pngDimensions(read('public' + url.pathname)), [size, size]);
  }
  assert.deepEqual(read('public/pwa-512x512.png'), read('public/logo.png'));
});
test('Apple home-screen icon matches the existing KaryaHR PWA icon', () => {
  const tag = html.match(/<link\s+rel="apple-touch-icon"[^>]*>/)?.[0];
  assert.ok(tag);
  assert.match(tag, /sizes="192x192"/);
  assert.match(tag, /href="\/apple-touch-icon\.png\?v=4123b1a"/);
  assert.deepEqual(read('public/apple-touch-icon.png'), read('public/pwa-192x192.png'));
  assert.deepEqual(pngDimensions(read('public/apple-touch-icon.png')), [192, 192]);
});
