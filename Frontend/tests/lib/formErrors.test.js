import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  formatErrorAnnouncement,
  getFieldErrorMessages,
  getNewErrorFields,
} from '../../src/components/ui/formErrors.js';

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

test('getNewErrorFields solo devuelve los campos con un error nuevo o distinto', () => {
  const previous = { email: 'El email es obligatorio', password: 'La contraseña es obligatoria' };
  const current = { email: 'Email no válido', password: 'La contraseña es obligatoria', name: 'Ya existe' };

  assert.deepEqual(getNewErrorFields(previous, current), ['email', 'name']);
});

test('getNewErrorFields no devuelve nada si los errores no cambian o desaparecen', () => {
  const previous = { email: 'Email no válido' };

  assert.deepEqual(getNewErrorFields(previous, { email: 'Email no válido' }), []);
  assert.deepEqual(getNewErrorFields(previous, {}), []);
});

test('formatErrorAnnouncement antepone la etiqueta y no repite el punto final', () => {
  assert.equal(
    formatErrorAnnouncement([
      { label: 'Email', message: 'El email ya está en uso.' },
      { label: 'Contraseña ', message: 'La contraseña debe tener al menos 8 caracteres' },
    ]),
    'Email: El email ya está en uso. Contraseña: La contraseña debe tener al menos 8 caracteres',
  );
});

test('formatErrorAnnouncement deja solo el mensaje si el campo no tiene etiqueta', () => {
  assert.equal(formatErrorAnnouncement([{ label: '', message: 'Algo ha fallado' }, { message: 'Otro.' }]), 'Algo ha fallado. Otro');
  assert.equal(formatErrorAnnouncement([]), '');
});
