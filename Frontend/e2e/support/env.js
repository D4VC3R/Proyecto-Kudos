// Direcciones de los tests E2E: la API (Laravel con la base de datos de los E2E) y la SPA compilada contra
// ella. En el CI y en Docker son las mismas; E2E_API_URL solo hace falta si la API escucha en otro sitio.
export const API_URL = process.env.E2E_API_URL ?? 'http://127.0.0.1:8000';
export const APP_URL = 'http://127.0.0.1:4174';

// IDs fijos de Database\Seeders\E2eSeeder (Backend/database/seeders/E2eSeeder.php).
export const VOTE_ITEM = { id: '0e2e0000-0000-4000-8000-000000000001', category: 'series', name: 'Serie de prueba E2E' };
export const LIST_ITEM = { id: '0e2e0000-0000-4000-8000-000000000002', category: 'peliculas', name: 'Película de prueba E2E' };
