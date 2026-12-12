import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
  forgotPasswordSchema,
  loginSchema,
  profileSchema,
  proposalSchema,
  registerSchema,
  resetPasswordSchema,
} from '../../src/lib/schemas.js';

// El resolver de react-hook-form enseña, por campo, el primer error que devuelve el esquema.
const firstErrors = (schema, values) => {
  const result = schema.safeParse(values);
  if (result.success) return {};
  const errors = {};
  for (const issue of result.error.issues) {
    const path = issue.path.join('.');
    errors[path] ??= issue.message;
  }
  return errors;
};

const validProfile = {
  avatar: '',
  biography: null,
  city: null,
  birthdate: null,
  username: '',
  is_public: false,
};

test('login: el email vacío dice que es obligatorio antes que el formato', () => {
  assert.deepEqual(firstErrors(loginSchema, { email: '', password: '' }), {
    email: 'El email es obligatorio',
    password: 'La contraseña es obligatoria',
  });
});

test('login: un email mal formado avisa del formato', () => {
  assert.deepEqual(firstErrors(loginSchema, { email: 'ana@', password: 'x' }), { email: 'Email no válido' });
  assert.equal(loginSchema.safeParse({ email: 'ana@kudos.es', password: 'x' }).success, true);
});

test('registro: valida longitudes, casillas y que las contraseñas coincidan', () => {
  const valid = {
    name: 'Ana',
    email: 'ana@kudos.es',
    password: '12345678',
    password_confirmation: '12345678',
    accept_privacy: true,
    age_confirmation: true,
  };
  assert.equal(registerSchema.safeParse(valid).success, true);

  assert.deepEqual(firstErrors(registerSchema, { ...valid, name: 'A', password: '123', accept_privacy: false, age_confirmation: false }), {
    name: 'El nombre debe tener al menos 2 caracteres',
    password: 'La contraseña debe tener al menos 8 caracteres',
    accept_privacy: 'Debes aceptar la política de privacidad',
    age_confirmation: 'Debes confirmar que tienes 14 años o más',
  });
  assert.deepEqual(firstErrors(registerSchema, { ...valid, password_confirmation: '87654321' }), {
    password_confirmation: 'Las contraseñas no coinciden',
  });
});

test('perfil: el nombre de usuario se pasa a minúsculas y se recorta antes de validar', () => {
  const result = profileSchema.safeParse({ ...validProfile, username: '  Ana_99 ' });
  assert.equal(result.success, true);
  assert.equal(result.data.username, 'ana_99');
});

test('perfil: rechaza un nombre de usuario con caracteres no permitidos', () => {
  assert.deepEqual(firstErrors(profileSchema, { ...validProfile, username: 'añá' }), {
    username: 'Entre 3 y 30 caracteres: minúsculas sin tildes, números y guion bajo',
  });
});

test('perfil: un perfil público exige nombre de usuario', () => {
  assert.deepEqual(firstErrors(profileSchema, { ...validProfile, is_public: true }), {
    is_public: 'Elige un nombre de usuario para hacer público tu perfil',
  });
  assert.equal(profileSchema.safeParse({ ...validProfile, is_public: true, username: 'ana' }).success, true);
});

test('perfil: el avatar admite una URL, vacío o null, y los textos tienen máximo', () => {
  assert.equal(profileSchema.safeParse({ ...validProfile, avatar: 'https://kudos.es/a.png' }).success, true);
  assert.equal(profileSchema.safeParse({ ...validProfile, avatar: null }).success, true);
  assert.equal(profileSchema.safeParse({ ...validProfile, avatar: 'no es una url' }).success, false);
  assert.deepEqual(firstErrors(profileSchema, { ...validProfile, biography: 'a'.repeat(501), city: 'a'.repeat(101) }), {
    biography: 'Máximo 500 caracteres',
    city: 'Máximo 100 caracteres',
  });
});

test('propuesta: valida título, descripción e imagen opcional', () => {
  const valid = { name: 'Dune', description: 'Una descripción de más de veinte caracteres.' };
  assert.equal(proposalSchema.safeParse(valid).success, true);
  assert.equal(proposalSchema.safeParse({ ...valid, image_path: '' }).success, true);

  assert.deepEqual(firstErrors(proposalSchema, { name: 'D', description: 'corta', image_path: 'no-url' }), {
    name: 'El título debe tener al menos 2 caracteres',
    description: 'La descripción debe ser detallada (mínimo 20 caracteres)',
    image_path: 'La imagen debe ser una URL válida',
  });
  assert.deepEqual(firstErrors(proposalSchema, { name: 'a'.repeat(51), description: 'a'.repeat(2001) }), {
    name: 'El título es muy largo',
    description: 'La descripción es muy larga',
  });
});

test('propuesta: acepta una URL de imagen con espacios alrededor y la recorta', () => {
  const result = proposalSchema.safeParse({
    name: 'Dune',
    description: 'Una descripción de más de veinte caracteres.',
    image_path: '  https://kudos.es/dune.jpg ',
  });
  assert.equal(result.success, true);
  assert.equal(result.data.image_path, 'https://kudos.es/dune.jpg');
});

test('recuperar contraseña: email obligatorio y con formato', () => {
  assert.deepEqual(firstErrors(forgotPasswordSchema, { email: '' }), { email: 'El email es obligatorio' });
  assert.deepEqual(firstErrors(forgotPasswordSchema, { email: 'ana' }), { email: 'Formato de email inválido' });
});

test('restablecer contraseña: longitud mínima, confirmación y coincidencia', () => {
  assert.deepEqual(firstErrors(resetPasswordSchema, { password: '123', password_confirmation: '' }), {
    password: 'La contraseña debe tener al menos 8 caracteres',
    password_confirmation: 'Debes confirmar la contraseña',
  });
  assert.deepEqual(firstErrors(resetPasswordSchema, { password: '12345678', password_confirmation: '12345679' }), {
    password_confirmation: 'Las contraseñas no coinciden',
  });
  assert.equal(resetPasswordSchema.safeParse({ password: '12345678', password_confirmation: '12345678' }).success, true);
});
