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

const newPassword = {
  password: z.string().check(z.minLength(8, 'La contraseña debe tener al menos 8 caracteres')),
  password_confirmation: z.string(),
};
const passwordsMatch = z.refine((data) => data.password === data.password_confirmation, {
  error: 'Las contraseñas no coinciden',
  path: ['password_confirmation'],
});

// La fecha de nacimiento la valida la API. `password` es la contraseña actual, y solo existe al cambiar el correo o el
// nombre de usuario.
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

// Sin reglas de formato: la API también acepta el correo de las cuentas que lo tienen.
export const loginSchema = z.object({
  username: z.string().check(z.trim(), z.minLength(1, 'El nombre de usuario es obligatorio')),
  password: z.string().check(z.minLength(1, 'La contraseña es obligatoria')),
  remember: z.optional(z.boolean()),
});

export const registerSchema = z.object({
  username,
  ...newPassword,
  accept_privacy: z.literal(true, {error: 'Debes aceptar la política de privacidad'}),
  age_confirmation: z.literal(true, {error: 'Debes confirmar que tienes 14 años o más'}),
}).check(passwordsMatch);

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

// El código no lleva más reglas: la API admite minúsculas, espacios y que falten guiones.
export const recoverAccountSchema = z.object({
  username,
  recovery_code: z.string().check(z.trim(), z.minLength(1, 'El código de recuperación es obligatorio')),
  ...newPassword,
}).check(passwordsMatch);

// Las columnas de un archivo de notas, elegidas a mano: cada una es su posición. `scale` es sobre cuánto están las notas.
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
