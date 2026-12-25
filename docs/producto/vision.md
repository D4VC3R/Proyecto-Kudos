# Visión de producto

Es responsabilidad del humano. Los agentes la leen para entender el porqué, pero **no la modifican** sin permiso.

> **"Encuentra a gente con tus gustos y descubre lo próximo que te va a gustar: pelis, series, juegos y destinos, en español."**

## 1. Problema y enfoque

**El problema que resuelve Kudos:** los gustos culturales dicen mucho de una persona, pero las plataformas los usan para recomendar contenido, no para conectar a la gente. Encontrar a alguien con quien compartir una serie, un juego o un viaje sigue dependiendo de la suerte.

**El enfoque:** cada valoración construye tu perfil de gustos. Ese perfil sirve para dos cosas:
1. **Descubrir contenido:** por lo que te ha gustado, por lo que les gusta a las personas parecidas a ti y por las relaciones entre categorías (la ciudad donde transcurre tu juego favorito, la película en la que se inspira).
2. **Descubrir personas:** afinidad entre usuarios a partir de lo que han valorado los dos, y una conexión mutua que abre un chat privado. Una especie de Tinder donde lo que te empareja son tus gustos.

**Principios:**
1. **Categorías vivas y completas.** Una ficha sin imagen ni descripción no sale en la portada ni en la cola. Antes de añadir una categoría se estudian los términos y la cobertura en español de su fuente.
2. **Cada interacción aporta al perfil.** Valorar, "me interesa" (*wishlist*) y "no me interesa" alimentan la afinidad y las recomendaciones.
3. **Arranque en frío resuelto, no ignorado.** Con pocos usuarios la afinidad sale vacía: importar valoraciones de otros servicios, comparar gustos con un enlace y el onboarding llenan el perfil desde el primer día. La afinidad solo se muestra con suficientes ítems en común.
4. **Seguridad por diseño.** Aparecer en el descubrimiento de personas es opcional; el chat solo se abre con conexión mutua; hay bloqueo, reportes (DSA) y límites de envío. Los mensajes entran en la exportación y el borrado de la cuenta (RGPD).
5. **Coste cero y legalidad:** APIs gratuitas respetando sus términos; sin publicidad ni pagos.

## 2. Decisiones tomadas

| Tema | Decisión |
|---|---|
| Categorías vivas | Películas y Series (TMDB); Videojuegos (IGDB, con la descripción de Steam o Wikipedia ES); Destinos = ciudades y países (Wikidata, Wikipedia ES, Commons, OSM) |
| Categorías que salen | Los volcados de libros, álbumes y artistas se borraron por sus licencias y no se reimportan. Políticos se eliminó (atrae toxicidad) |
| Idioma | Solo español, sin traducción automática en el servidor |
| Escala *(22-12-2026)* | Notas de 0 a 100, guardadas en `rating` |
| Ranking | Media bayesiana con `m` configurable y bajo |
| Cara a cara | Solo como ranking **personal**, nunca global, hasta que haya volumen |
| Edad *(11-12-2026)* | Se mantiene la declaración de **14 años o más** en el registro, con acceso a todo, también al chat. Si se aprueba la ley de protección de menores en entornos digitales, que sube la edad de consentimiento a 16, se revisa |
| Imágenes de la galería *(11-12-2026)* | Se enlazan desde las CDN de TMDB, IGDB y Wikimedia, sin descargarlas. La política de privacidad lo explica. Los tráileres se cargan solo al pulsar, con `youtube-nocookie.com` |
| Personas *(11-12-2026)* | Actores y directores tienen ficha informativa con su filmografía; no son una categoría votable |
| Categoría nueva *(25-12-2026)* | Música, con el álbum como título y portadas sin licencia con condiciones, tras el [estudio](../integraciones/estudio-categoria-nueva.md) de Música, Libros y Juegos de mesa |

## 3. Aplazado: no implementar sin orden del humano

| Función | Se activa cuando… |
|---|---|
| Elo global, reputación, retos, trivia | sin umbral |
| Edición comunitaria tipo wiki | de momento, solo propuestas que revisa el admin |
| Personas como categoría votable | si el humano lo decide tras ver las fichas de persona |
| Anime | después de la primera categoría nueva |

Lo que estaba aplazado en Kudos 2.0 y ahora entra en las etapas: el filtrado colaborativo, la compatibilidad entre usuarios, los *follows* y el *feed*, y `item_relations` (relaciones entre categorías).

## 4. Métricas (comando `kudos:metrics`)

- Usuarios activos por semana (al menos un voto o comentario; importar no cuenta).
- Votos al día y su reparto por tipo (`vote`, `want`, `not_interested`).
- Porcentaje de ítems con al menos 5 valoraciones.
- Listas creadas y listas con al menos un "me gusta".
- Por semana: conexiones mutuas nuevas, conversaciones con respuesta, enlaces de comparación usados e importaciones terminadas, con sus títulos.
- Personas con «Almas gemelas» activado y porcentaje de usuarios activos con alguna persona afín.

Definiciones exactas: [backend/arquitectura.md](../backend/arquitectura.md) §2 (Métricas).
