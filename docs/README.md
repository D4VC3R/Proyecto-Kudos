# Documentación de Kudos

Kudos es una comunidad para valorar películas, series, videojuegos y destinos, en español, con un catálogo importado de APIs gratuitas. Restricciones de partida: coste cero y sin ánimo de lucro, un VPS de 4 GB compartido y un solo desarrollador.

## Empezar

- [infra/entorno-local.md](infra/entorno-local.md): levantar la API y la web con Docker, tests y problemas frecuentes.
- [guia-agentes.md](guia-agentes.md): reglas de trabajo, definición de "hecho", commits y PR.
- [producto/vision.md](producto/vision.md): qué es Kudos, decisiones de producto, funciones aplazadas y métricas.

## Arquitectura

- [arquitectura.md](arquitectura.md): **la puerta de entrada**. Las piezas, las capas, los dominios y dónde va cada cosa.
- [adr/](adr/README.md): decisiones de arquitectura y su porqué.
- [backend/arquitectura.md](backend/arquitectura.md): reglas de las capas, trampas conocidas y patrones.
- [backend/dominios.md](backend/dominios.md): reglas de cada parte del producto.
- [backend/api.md](backend/api.md): contrato JSON de la API.
- [backend/base-de-datos.md](backend/base-de-datos.md): esquema y detalle de las tablas.
- [backend/testing.md](backend/testing.md): `TestCase`, estructura de los tests, APIs falseadas y CI.
- [backend/rendimiento.md](backend/rendimiento.md): seeder de volumen (`VolumeSeeder`) y script que cuenta las consultas de la API (`Backend/scripts/`).
- [frontend/arquitectura.md](frontend/arquitectura.md): reglas de rutas y estilos, decisiones de UI y navegadores.
- [frontend/seo.md](frontend/seo.md): qué reciben los rastreadores, imagen para compartir e indexación.
- [frontend/e2e.md](frontend/e2e.md): tests E2E de Playwright, cómo se lanzan en Docker y su job del CI.
- [frontend/rendimiento.md](frontend/rendimiento.md): script de medición de CLS, LCP y alturas (`Frontend/scripts/perf/`).

## Catálogo e integraciones

- [integraciones/fuentes-externas.md](integraciones/fuentes-externas.md): APIs permitidas, sus reglas, endpoints y cobertura en español.
- [integraciones/pipeline-catalogo.md](integraciones/pipeline-catalogo.md): módulo `app/Catalog`: contratos, importación, refresco y tareas programadas.
- [integraciones/estudio-categoria-nueva.md](integraciones/estudio-categoria-nueva.md): comparación de Música, Libros y Juegos de mesa para la categoría nueva (se eligió Música), con términos, cobertura en español y recomendación.

## Producción

- [infra/produccion.md](infra/produccion.md): servicios, memoria y variables de entorno.
- [infra/puesta-en-marcha.md](infra/puesta-en-marcha.md): del VPS vacío a la web funcionando, y cómo volver a empezar desde cero.
- [infra/operacion.md](infra/operacion.md): desplegar y volver atrás, copias, vigilancia y tareas programadas.
- [../deploy/README.md](../deploy/README.md): qué es cada archivo de `deploy/`.

## Legal

- [legal/cumplimiento.md](legal/cumplimiento.md): atribuciones, contenido de terceros, DSA y RGPD.

## Histórico

Las tareas viven en [GitHub Issues](https://github.com/D4VC3R/Proyecto-Kudos/issues). El histórico de Kudos 2.0 (fichas de las fases 0–5 y del rediseño) está en la etiqueta `roadmap-2.0` del repositorio.

Las auditorías de diciembre de 2026 (frontend, backend, rendimiento y memoria), con sus medidas y sus hallazgos, se retiraron al cerrar sus issues: siguen en [`docs/auditorias/`](https://github.com/D4VC3R/Proyecto-Kudos/tree/cab1d33/docs/auditorias) del commit `cab1d33`.
