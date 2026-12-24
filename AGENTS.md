# Instrucciones para agentes de IA

Kudos: catálogo y votaciones de películas, series, videojuegos y destinos, para encontrar contenido y personas con gustos afines. Antes de tocar nada:

1. [docs/guia-agentes.md](docs/guia-agentes.md): reglas R1–R14, definición de "hecho", commits y PR. **Obligatoria.**
2. [docs/arquitectura.md](docs/arquitectura.md): qué piezas hay, las capas, los dominios y dónde va cada archivo.
3. Las tareas son [issues de GitHub](https://github.com/D4VC3R/Proyecto-Kudos/issues) con la etiqueta `etapa-N`. Para resolverlas de forma automática, usa la skill `/ciclo-tareas` (guía §2).

Lo esencial:
- Nada entra en `main` sin un PR con el CI en verde; las ramas son `etapa-N/<issue>-descripcion`.
- El backend se ejecuta siempre con Sail (`./vendor/bin/sail test`, `./vendor/bin/sail artisan …`), nunca con el PHP del host.
- Los tests van sobre PostgreSQL (`testing`), nunca sobre SQLite, y ninguno llama a una API externa real.
- Prohibido sin permiso: producción, el VPS, `deploy.sh` y las APIs de pago.
- Idioma: el código en inglés; los comentarios, los textos de usuario y los commits en español (`Área: descripción`).
