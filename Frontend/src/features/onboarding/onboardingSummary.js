/**
 * Qué hay en cada página de «Mi Kudos» que enseña el resumen, por su ruta. `dnaText` es el de «Lo tuyo» de la portada y
 * `profile` puede no haber llegado.
 */
export const getSummaryTexts = ({ dnaText, profile }) => ({
  '/profile/dna': dnaText,
  '/wishlist': 'Lo que quieres ver, jugar o visitar',
  '/mis-listas': 'Tus títulos, ordenados como quieras',
  '/almas-gemelas': profile?.soulmates_enabled
    ? 'Las personas que más coinciden contigo'
    : 'Personas con tus gustos. Se activa ahí o en Ajustes',
  '/conexiones': profile?.soulmates_enabled ? 'Las personas con las que conectes' : 'Aparecen al usar «Almas gemelas»',
  '/profile/compare': 'Un enlace para comparar tus gustos con alguien',
  '/importar': 'Trae tus notas de otra web',
  '/profile/settings': 'Lo que compartes, tus plataformas y tus datos',
});
