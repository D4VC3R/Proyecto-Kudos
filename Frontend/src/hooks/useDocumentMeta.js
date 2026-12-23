import { useEffect } from 'react';

/** Devuelve la etiqueta `<meta name="...">` del `<head>`; si no existe y `create` es true, la crea. */
const getMetaTag = (name, create) => {
  let tag = document.head.querySelector(`meta[name="${name}"]`);
  if (!tag && create) {
    tag = document.createElement('meta');
    tag.setAttribute('name', name);
    document.head.appendChild(tag);
  }
  return tag;
};

/**
 * Fija el título, la descripción y, si hace falta, `noindex` mientras la página está montada, y al desmontar
 * deja el `<head>` como estaba. Es lo que ven los buscadores que ejecutan JavaScript; los demás rastreadores
 * reciben las mismas meta desde `api/meta.js`.
 *
 * @param {{ title?: string, description?: string, robots?: string } | null} meta Con `null` no hace nada
 *   (por ejemplo, mientras la categoría aún no se ha cargado).
 */
export const useDocumentMeta = (meta) => {
  const title = meta?.title;
  const description = meta?.description;
  const robots = meta?.robots;

  useEffect(() => {
    const restore = [];

    if (title) {
      const previous = document.title;
      document.title = title;
      restore.push(() => { document.title = previous; });
    }

    if (description) {
      const existing = getMetaTag('description', false);
      const tag = existing ?? getMetaTag('description', true);
      const previous = existing ? existing.getAttribute('content') : null;
      tag.setAttribute('content', description);
      restore.push(() => {
        if (previous === null) tag.remove();
        else tag.setAttribute('content', previous);
      });
    }

    if (robots) {
      const tag = getMetaTag('robots', true);
      tag.setAttribute('content', robots);
      restore.push(() => tag.remove());
    }

    return () => restore.forEach((undo) => undo());
  }, [title, description, robots]);
};
