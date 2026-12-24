const LANGUAGE_NAMES = new Intl.DisplayNames('es', { type: 'language', fallback: 'none' });

// El idioma del tráiler en español («inglés»), o null si es el español o no se sabe (los videojuegos).
export const getTrailerLanguage = ({ language }) => {
  if (!language || language === 'es') return null;
  // TMDB llama `cn` al cantonés, que en ISO 639 es `yue`.
  return LANGUAGE_NAMES.of(language === 'cn' ? 'yue' : language) ?? null;
};
