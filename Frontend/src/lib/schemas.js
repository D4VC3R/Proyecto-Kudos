// `zod/mini` valida igual que `zod`, pero con funciones sueltas en vez de métodos encadenados: el bundler deja
// fuera lo que no se usa y el chunk de los formularios pesa mucho menos. No trae los mensajes en inglés por
// defecto, así que cada regla lleva el suyo.
import * as z from 'zod/mini';

/**
 * Esquema de validación para el formulario de perfil.
 * Reglas:
 * - avatar: Debe ser una URL válida o puede estar vacío (null o cadena vacía).
 * - biography: Máximo 500 caracteres, puede ser nulo.
 * - city: Máximo 100 caracteres, puede ser nulo.
 * - birthdate: Puede ser nulo (se valida en el backend).
 * - username: Vacío (sin nombre) o 3–30 caracteres [a-z0-9_]; se pasa a minúsculas antes de validar.
 * - is_public: Perfil público; exige un nombre de usuario.
 * */
export const profileSchema = z.object({
  avatar: z.nullable(z.union([z.string().check(z.url('Debe ser una URL válida')), z.literal('')])),
  biography: z.nullable(z.string().check(z.maxLength(500, 'Máximo 500 caracteres'))),
  city: z.nullable(z.string().check(z.maxLength(100, 'Máximo 100 caracteres'))),
  birthdate: z.nullable(z.string()),
  // Perfil público: vacío = sin nombre de usuario. Se pasa a minúsculas antes de validar.
  username: z.union([
    z.literal(''),
    z.string().check(
      z.trim(),
      z.toLowerCase(),
      z.regex(/^[a-z0-9_]{3,30}$/, 'Entre 3 y 30 caracteres: minúsculas sin tildes, números y guion bajo'),
    ),
  ]),
  is_public: z.boolean(),
}).check(z.refine((data) => !data.is_public || data.username !== '', {
  error: 'Elige un nombre de usuario para hacer público tu perfil',
  path: ['is_public'],
}));

// `z.string().check(z.minLength(1), z.email())` en vez de `z.email()`: las reglas se comprueban en orden y el
// formulario enseña el primer error, así que el email vacío sigue dando «obligatorio» (z.email() comprobaría antes
// el formato). Por lo mismo, `z.trim()` va antes de `z.url()` para aceptar una URL con espacios alrededor.
/**
 * Esquema de validación para el formulario de login.
 * Reglas:
 * - email: Requerido, debe ser un email válido.
 * - password: Requerido.
 * - remember: Opcional ("Recordarme": la sesión dura 30 días en lugar de caducar tras 2 horas sin actividad).
 * */
export const loginSchema = z.object({
  email: z.string().check(z.minLength(1, 'El email es obligatorio'), z.email('Email no válido')),
  password: z.string().check(z.minLength(1, 'La contraseña es obligatoria')),
  remember: z.optional(z.boolean()),
});

/**
 * Esquema de validación para el formulario de registro.
 * Reglas:
 * - name: Requerido, mínimo 2 caracteres.
 * - email: Requerido, debe ser un email válido.
 * - password: Requerido, mínimo 8 caracteres.
 * - password_confirmation: Requerido, debe coincidir con password.
 * - accept_privacy: Debe estar marcada (política de privacidad).
 * - age_confirmation: Debe estar marcada (14 años o más).
 * */
export const registerSchema = z.object({
  name: z.string().check(z.minLength(2, 'El nombre debe tener al menos 2 caracteres')),
  email: z.string().check(z.minLength(1, 'El email es obligatorio'), z.email('Email no válido')),
  password: z.string().check(z.minLength(8, 'La contraseña debe tener al menos 8 caracteres')),
  password_confirmation: z.string(),
  accept_privacy: z.literal(true, {error: 'Debes aceptar la política de privacidad'}),
  age_confirmation: z.literal(true, {error: 'Debes confirmar que tienes 14 años o más'}),
}).check(z.refine((data) => data.password === data.password_confirmation, {
  error: "Las contraseñas no coinciden",
  path: ["password_confirmation"],
}));

/**
 * Esquema de validación para el formulario de propuesta.
 * Reglas:
 * - name: Requerido, mínimo 2 caracteres, máximo 50 caracteres.
 * - description: Requerido, mínimo 20 caracteres, máximo 2000 caracteres.
 * - image_path: Opcional, si se proporciona debe ser una URL válida.
 * */
export const proposalSchema = z.object({
  name: z.string().check(
    z.minLength(2, 'El título debe tener al menos 2 caracteres'),
    z.maxLength(50, 'El título es muy largo'),
  ),
  description: z.string().check(
    z.minLength(20, 'La descripción debe ser detallada (mínimo 20 caracteres)'),
    z.maxLength(2000, 'La descripción es muy larga'),
  ),
  image_path: z.optional(z.union([
    z.string().check(z.trim(), z.url('La imagen debe ser una URL válida')),
    z.literal(''),
  ])),
});

/**
 * Esquema de validación para el formulario de olvido de contraseña.
 * Reglas:
 * - email: Requerido, debe ser un email válido.
 * */
export const forgotPasswordSchema = z.object({
  email: z.string().check(z.minLength(1, 'El email es obligatorio'), z.email('Formato de email inválido')),
});

/**
 * Esquema de validación para el formulario de restablecimiento de contraseña.
 * Reglas:
 * - password: Requerido, mínimo 8 caracteres.
 * - password_confirmation: Requerido, debe coincidir con password.
 * */
export const resetPasswordSchema = z.object({
  password: z.string().check(z.minLength(8, 'La contraseña debe tener al menos 8 caracteres')),
  password_confirmation: z.string().check(z.minLength(1, 'Debes confirmar la contraseña')),
}).check(z.refine((data) => data.password === data.password_confirmation, {
  error: "Las contraseñas no coinciden",
  path: ["password_confirmation"],
}));
