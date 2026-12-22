// Direcciones de los tests E2E: la API (Laravel con la base de datos de los E2E) y la SPA compilada contra
// ella. En el CI y en Docker son las mismas; E2E_API_URL solo hace falta si la API escucha en otro sitio.
export const API_URL = process.env.E2E_API_URL ?? 'http://127.0.0.1:8000';
export const APP_URL = 'http://127.0.0.1:4174';

// Datos fijos de Database\Seeders\E2eSeeder (Backend/database/seeders/E2eSeeder.php).
export const VOTE_ITEM = { id: '0e2e0000-0000-4000-8000-000000000001', category: 'series', name: 'Serie de prueba E2E' };
export const LIST_ITEM = { id: '0e2e0000-0000-4000-8000-000000000002', category: 'peliculas', name: 'Película de prueba E2E' };
// Los dos únicos videojuegos, sin géneros ni plataformas en común.
export const FILTER_ITEM = { id: '0e2e0000-0000-4000-8000-000000000003', category: 'videojuegos', name: 'Juego de rol E2E', genre: 'Rol', platform: 'PC' };
export const OTHER_FILTER_ITEM = { id: '0e2e0000-0000-4000-8000-000000000004', category: 'videojuegos', name: 'Juego de estrategia E2E', genre: 'Estrategia', platform: 'Switch' };
export const PLACE_ITEM = { id: '0e2e0000-0000-4000-8000-000000000005', category: 'destinos', name: 'Destino de prueba E2E' };
// Dramas de los 90. Con los cinco anteriores son diez títulos: los que hay que valorar para tener ADN cultural.
export const DRAMA_ITEM_IDS = ['06', '07', '08', '09', '10'].map((n) => `0e2e0000-0000-4000-8000-0000000000${n}`);
// Cuenta anterior al registro sin correo. La comparten los tests: que ninguno la modifique.
export const EMAIL_USER = { username: 'cuenta_con_correo', email: 'cuenta@kudos.test', password: 'contrasena-e2e-1234' };
// Modera en los tests, que también la comparten.
export const ADMIN_USER = { username: 'administradora_e2e', password: 'contrasena-e2e-1234' };
