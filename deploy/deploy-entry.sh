#!/usr/bin/env bash
# Script de entrada del despliegue desde el CI. Es la única orden que puede lanzar la clave SSH
# del workflow: authorized_keys la fija con command="…/deploy/deploy-entry.sh", así que lo que
# envíe el cliente no se ejecuta nunca; llega en SSH_ORIGINAL_COMMAND y aquí solo se acepta como
# etiqueta, validada antes de pasarla al script de despliegue.
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "$0")/.." && pwd)"

# El despliegue remoto siempre actualiza el código y siempre copia la base de datos: el entorno
# de la sesión SSH no puede saltarse ninguna de las dos cosas.
unset SKIP_PULL SKIP_BACKUP

tag="${SSH_ORIGINAL_COMMAND:-}"
# Solo el SHA corto con que el CI etiqueta las imágenes: ni "main" ni la construcción en el servidor.
if [[ ! "$tag" =~ ^[0-9a-f]{7}$ ]]; then
    # Sin repetir lo recibido: es entrada de un cliente no confiable.
    echo "Etiqueta no válida: se espera el SHA corto (7 caracteres hexadecimales)." >&2
    exit 1
fi

exec "$REPO_ROOT/deploy.sh" "$tag"
