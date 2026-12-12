import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  formatErrorAnnouncement,
  getFieldErrorMessages,
  getNewErrorMessages,
} from '../../src/lib/formErrors.js';

test('getFieldErrorMessages devuelve el mensaje de cada campo en orden', () => {
  const errors = {
    email: { type: 'invalid_format', message: 'Email no válido' },
    password: { type: 'too_small', message: 'La contraseña es obligatoria' },
  };

  assert.deepEqual(getFieldErrorMessages(errors), {
    email: 'Email no válido',
    password: 'La contraseña es obligatoria',
  });
});

test('getFieldErrorMessages ignora los errores sin texto y los valores vacíos', () => {
  assert.deepEqual(getFieldErrorMessages({ email: { type: 'manual' }, name: { message: '' } }), {});
  assert.deepEqual(getFieldErrorMessages(undefined), {});
  assert.deepEqual(getFieldErrorMessages(null), {});
});

test('getNewErrorMessages solo devuelve los errores nuevos o distintos', () => {
  const previous = { email: 'El email es obligatorio', password: 'La contraseña es obligatoria' };
  const current = { email: 'Email no válido', password: 'La contraseña es obligatoria', name: 'Ya existe' };

  assert.deepEqual(getNewErrorMessages(previous, current), ['Email no válido', 'Ya existe']);
});

test('getNewErrorMessages no devuelve nada si los errores no cambian o desaparecen', () => {
  const previous = { email: 'Email no válido' };

  assert.deepEqual(getNewErrorMessages(previous, { email: 'Email no válido' }), []);
  assert.deepEqual(getNewErrorMessages(previous, {}), []);
});

test('formatErrorAnnouncement une los mensajes sin repetir el punto final', () => {
  assert.equal(
    formatErrorAnnouncement(['El email ya está en uso.', 'La contraseña debe tener al menos 8 caracteres']),
    'El email ya está en uso. La contraseña debe tener al menos 8 caracteres',
  );
  assert.equal(formatErrorAnnouncement([]), '');
});
