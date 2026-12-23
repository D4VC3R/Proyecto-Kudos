import { test } from 'node:test';
import assert from 'node:assert/strict';
import { csrfCookieUrl } from '../../src/core/csrf.js';

const BASE = 'http://localhost:5174';

test('cuelga de la raíz de la API, no de /api', () => {
  assert.equal(csrfCookieUrl('https://api.kudos.dcerdan.es/api', BASE), 'https://api.kudos.dcerdan.es/sanctum/csrf-cookie');
  assert.equal(csrfCookieUrl('http://localhost:8095/api/', BASE), 'http://localhost:8095/sanctum/csrf-cookie');
});

test('respeta una API publicada bajo una subruta', () => {
  assert.equal(csrfCookieUrl('https://example.test/kudos/api', BASE), 'https://example.test/kudos/sanctum/csrf-cookie');
});

test('resuelve un VITE_API_URL relativo con la base', () => {
  assert.equal(csrfCookieUrl('/api', BASE), 'http://localhost:5174/sanctum/csrf-cookie');
});

test('sin el sufijo /api, la añade a la ruta tal cual', () => {
  assert.equal(csrfCookieUrl('http://127.0.0.1:8000', BASE), 'http://127.0.0.1:8000/sanctum/csrf-cookie');
});
