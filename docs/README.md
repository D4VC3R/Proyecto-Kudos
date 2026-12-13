# Documentación de Kudos

Kudos es una comunidad para valorar películas, series, videojuegos y destinos, en español, con un catálogo importado de APIs gratuitas. Restricciones de partida: coste cero y sin ánimo de lucro, un VPS de 4 GB compartido y un solo desarrollador.

## Empezar

- [infra/entorno-local.md](infra/entorno-local.md): levantar la API y la web con Docker, tests y problemas frecuentes.
- [guia-agentes.md](guia-agentes.md): reglas de trabajo, definición de "hecho", commits y PR (resumen en [../CONTRIBUTING.md](../CONTRIBUTING.md)).
- [producto/vision.md](producto/vision.md): qué es Kudos, decisiones de producto, funciones aplazadas y métricas.

## Arquitectura

- [adr/](adr/README.md): decisiones de arquitectura y su porqué.
- [backend/arquitectura.md](backend/arquitectura.md): capas, mapa por dominio, trampas conocidas y patrones.
- [backend/base-de-datos.md](backend/base-de-datos.md): esquema y detalle de las tablas.
- [backend/testing.md](backend/testing.md): `TestCase`, estructura de los tests, APIs falseadas y CI.
- [backend/rendimiento.md](backend/rendimiento.md): seeder de volumen (`VolumeSeeder`) y script que cuenta las consultas de la API (`Backend/scripts/perf/`).
- [frontend/arquitectura.md](frontend/arquitectura.md): estructura, rutas, estilos, temas y decisiones de UI.
- [frontend/e2e.md](frontend/e2e.md): tests E2E de Playwright, cómo se lanzan en Docker y su job del CI.
- [frontend/rendimiento.md](frontend/rendimiento.md): script de medición de CLS, LCP y alturas (`Frontend/scripts/perf/`).
- [../Backend/docs/api-contract.md](../Backend/docs/api-contract.md): contrato JSON de la API.

## Catálogo e integraciones

- [integraciones/fuentes-externas.md](integraciones/fuentes-externas.md): APIs permitidas, sus reglas, endpoints y cobertura en español.
- [integraciones/pipeline-catalogo.md](integraciones/pipeline-catalogo.md): módulo `app/Catalog`: contratos, importación, refresco y tareas programadas.

## Producción

- [infra/produccion.md](infra/produccion.md): servicios, variables de entorno, copias, imágenes, despliegue y *runbooks*.
- [../deploy/README.md](../deploy/README.md): puesta en marcha del VPS, Nginx del host y copias de seguridad.

## Legal

- [legal/cumplimiento.md](legal/cumplimiento.md): atribuciones, contenido de terceros, DSA y RGPD.

## Auditorías

Diagnósticos fechados del estado del proyecto; de cada uno salen issues.

- [auditorias/frontend.md](auditorias/frontend.md): estándares web (diálogos, menús, formularios, imágenes, transiciones, accesibilidad y tema oscuro), tamaño del bundle y plan de actualización de dependencias.
- [auditorias/backend.md](auditorias/backend.md): actualización a Laravel 13, autenticación (tokens frente a cookie `httpOnly`), patrones heredados, índices y documentación de la API.
- [auditorias/rendimiento.md](auditorias/rendimiento.md): transición tarjeta → ficha (grabada y medida), consultas de la API por página con datos de volumen y métricas web (LCP, CLS e INP) en local.
- [auditorias/memoria.md](auditorias/memoria.md): inventario de lo que crece en producción (tablas, imágenes, copias, logs y Redis), límites de memoria de `compose.prod.yml` frente a lo medido y propuesta de vigilancia barata.

Las tareas viven en [GitHub Issues](https://github.com/D4VC3R/Proyecto-Kudos/issues). El histórico de Kudos 2.0 (fichas de las fases 0–5 y del rediseño) está en la etiqueta `roadmap-2.0` del repositorio.
