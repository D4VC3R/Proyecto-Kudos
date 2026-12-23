// `zod/mini` valida igual que `zod`, pero con funciones sueltas en vez de métodos encadenados: el bundler deja
// fuera lo que no se usa y el chunk de los formularios pesa mucho menos. No trae los mensajes en inglés por
// defecto, así que cada regla lleva el suyo.
import * as z from 'zod/mini';

// El formato que pide el backend, que además rechaza los nombres repetidos y los reservados. Es a la vez la ayuda
// del campo y su mensaje de error.
export const USERNAME_FORMAT = 'Entre 3 y 30 caracteres: minúsculas sin tildes, números y guion bajo';

const username = z.string().check(
  z.trim(),
  z.toLowerCase(),
  z.regex(/^[a-z0-9_]{3,30}$/, USERNAME_FORMAT),
);

/**
 * Esquema de validación para el formulario de perfil.
 * Reglas:
 * - avatar: Debe ser una URL válida o puede estar vacío (null o cadena vacía).
 * - biography: Máximo 500 caracteres, puede ser nulo.
 * - city: Máximo 100 caracteres, puede ser nulo.
 * - birthdate: Puede ser nulo (se valida en el backend).
 * - email: Un correo válido o vacío (la cuenta se queda sin él).
 * - username: Requerido, 3–30 caracteres [a-z0-9_].
 * - password: La contraseña actual, requerida al cambiar el correo o el nombre de usuario (si no, el campo no existe).
 * - is_public: Perfil público.
 * - show_dna: El ADN cultural en el perfil público.
 * - wishlist_matches_enabled: «Qué vemos juntos» con las conexiones.
 * - ratings_visible_to_connections: sus notas, con su nombre, ante sus conexiones.
 * */
export const profileSchema = z.object({
  avatar: z.nullable(z.union([z.string().check(z.url('Debe ser una URL válida')), z.literal('')])),
  biography: z.nullable(z.string().check(z.maxLength(500, 'Máximo 500 caracteres'))),
  city: z.nullable(z.string().check(z.maxLength(100, 'Máximo 100 caracteres'))),
  birthdate: z.nullable(z.string()),
  // `z.trim()` va antes: las reglas se comprueban en orden y así se acepta un correo con espacios alrededor.
  email: z.union([z.string().check(z.trim(), z.email('El correo electrónico no es válido')), z.literal('')]),
  username,
  password: z.optional(z.string().check(z.minLength(1, 'La contraseña es obligatoria'))),
  is_public: z.boolean(),
  show_dna: z.boolean(),
  wishlist_matches_enabled: z.boolean(),
  ratings_visible_to_connections: z.boolean(),
});

/**
 * Esquema de validación para el formulario de login.
 * Reglas:
 * - username: Requerido. Sin más reglas: la API también acepta el correo de las cuentas que lo tienen.
 * - password: Requerido.
 * - remember: Opcional ("Recordarme": la sesión dura 30 días en lugar de caducar tras 2 horas sin actividad).
 * */
export const loginSchema = z.object({
  username: z.string().check(z.trim(), z.minLength(1, 'El nombre de usuario es obligatorio')),
  password: z.string().check(z.minLength(1, 'La contraseña es obligatoria')),
  remember: z.optional(z.boolean()),
});

/**
 * Esquema de validación para el formulario de registro.
 * Reglas:
 * - username: Requerido, 3–30 caracteres [a-z0-9_].
 * - password: Requerido, mínimo 8 caracteres.
 * - password_confirmation: Requerido, debe coincidir con password.
 * - accept_privacy: Debe estar marcada (política de privacidad).
 * - age_confirmation: Debe estar marcada (14 años o más).
 * */
export const registerSchema = z.object({
  username,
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
 * Esquema de validación para recuperar la cuenta con su código.
 * Reglas:
 * - username: Requerido, 3–30 caracteres [a-z0-9_].
 * - recovery_code: Requerido. Sin más reglas: la API admite minúsculas, espacios y que falten guiones.
 * - password: Requerido, mínimo 8 caracteres.
 * - password_confirmation: Requerido, debe coincidir con password.
 * */
export const recoverAccountSchema = z.object({
  username,
  recovery_code: z.string().check(z.trim(), z.minLength(1, 'El código de recuperación es obligatorio')),
  password: z.string().check(z.minLength(8, 'La contraseña debe tener al menos 8 caracteres')),
  password_confirmation: z.string(),
}).check(z.refine((data) => data.password === data.password_confirmation, {
  error: "Las contraseñas no coinciden",
  path: ["password_confirmation"],
}));

/**
 * Esquema de validación para elegir a mano las columnas de un archivo de notas. Cada columna es su posición.
 * Reglas:
 * - title y rating: Requeridas y distintas.
 * - year y category: Opcionales (vacías).
 * - scale: Sobre cuánto están las notas (5, 10 o 100).
 * */
export const importColumnsSchema = z.object({
  title: z.string().check(z.minLength(1, 'Elige la columna del título')),
  rating: z.string().check(z.minLength(1, 'Elige la columna de la nota')),
  year: z.string(),
  category: z.string(),
  scale: z.enum(['5', '10', '100'], {error: 'Elige sobre cuánto están las notas'}),
}).check(z.refine((data) => data.title !== data.rating, {
  error: 'Elige una columna distinta de la del título',
  path: ['rating'],
}));
