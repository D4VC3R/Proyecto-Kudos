import { createShareImageHandler } from './_lib/shareImage.js';

/**
 * Vercel Function: dibuja la `og:image` (1200 × 630) de los perfiles públicos que enseñan su ADN y de los enlaces de
 * comparación. La piden las redes: la URL la pone `api/meta.js`. Lee VITE_API_URL del entorno de Vercel.
 */
export default createShareImageHandler();
