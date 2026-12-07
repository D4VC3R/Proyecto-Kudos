import { test } from 'node:test';
import assert from 'node:assert/strict';
import { isTrustedVerifyUrl } from '../../src/lib/verifyEmail.js';

const API = 'http://localhost:8095/api';
const BASE = 'http://localhost:5174';

test('acepta el enlace firmado de la API', () => {
  assert.equal(isTrustedVerifyUrl('http://localhost:8095/api/verify-email/1/abc?expires=1&signature=x', API, BASE), true);
});

test('rechaza otro origen', () => {
  assert.equal(isTrustedVerifyUrl('https://evil.example/api/verify-email/1/abc', API, BASE), false);
});

test('rechaza el mismo host con otro protocolo o puerto', () => {
  assert.equal(isTrustedVerifyUrl('https://localhost:8095/api/verify-email/1/abc', API, BASE), false);
  assert.equal(isTrustedVerifyUrl('http://localhost:9999/api/verify-email/1/abc', API, BASE), false);
});

test('rechaza otra ruta de la API', () => {
  assert.equal(isTrustedVerifyUrl('http://localhost:8095/api/profile', API, BASE), false);
});

test('rechaza valores no válidos', () => {
  assert.equal(isTrustedVerifyUrl(null, API, BASE), false);
  assert.equal(isTrustedVerifyUrl('', API, BASE), false);
  assert.equal(isTrustedVerifyUrl('javascript:alert(1)', API, BASE), false);
  assert.equal(isTrustedVerifyUrl('/api/verify-email/1/abc', API, BASE), false);
});

test('resuelve un VITE_API_URL relativo con la base', () => {
  assert.equal(isTrustedVerifyUrl('http://localhost:5174/api/verify-email/1/a', '/api', BASE), true);
});
