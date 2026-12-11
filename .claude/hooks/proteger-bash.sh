#!/usr/bin/env bash
# Hook PreToolUse de Bash: bloquea los comandos que rompen las reglas R2, R3 y R11 de docs/guia-agentes.md.
# Salir con 2 hace que Claude Code cancele el comando y le enseñe el motivo al agente.
set -u

cmd=$(jq -r '.tool_input.command // empty')
[ -z "$cmd" ] && exit 0

block() {
  echo "Bloqueado por .claude/hooks/proteger-bash.sh: $1" >&2
  exit 2
}

# Tras un heredoc vienen datos (un mensaje de commit, la descripción de un PR), no comandos: solo se mira la primera línea.
if grep -q '<<' <<<"$cmd"; then
  cmd=$(head -n 1 <<<"$cmd")
fi

if grep -qiE 'DB_CONNECTION=sqlite' <<<"$cmd"; then
  block "los tests van sobre PostgreSQL (testing), nunca sobre SQLite (R3)."
fi

while IFS= read -r segment; do
  # Fuera espacios y paréntesis iniciales, y las asignaciones VAR=valor delante del comando.
  segment="${segment#"${segment%%[![:space:]()]*}"}"
  while [[ $segment =~ ^[A-Za-z_][A-Za-z0-9_]*=[^[:space:]]*[[:space:]]+(.*)$ ]]; do
    segment="${BASH_REMATCH[1]}"
  done
  first="${segment%%[[:space:]]*}"

  case "$first" in
    php | php[0-9]* | composer | artisan | ./artisan)
      block "PHP, Artisan y Composer se ejecutan dentro de Sail (./vendor/bin/sail …), nunca en el host (R2)."
      ;;
    vendor/bin/* | ./vendor/bin/* | Backend/vendor/bin/* | ./Backend/vendor/bin/*)
      [[ $first == *vendor/bin/sail ]] ||
        block "las herramientas de vendor/bin se ejecutan con Sail: ./vendor/bin/sail pint, ./vendor/bin/sail test… (R2)."
      ;;
    git)
      if [[ $segment =~ ^git[[:space:]]+commit ]] && [ "$(git branch --show-current 2>/dev/null)" = main ]; then
        block "en main no se hace ningún commit: crea la rama de la issue, etapa-N/<issue>-descripcion (R11)."
      fi
      ;;
  esac
done < <(sed -E 's/(&&|\|\||;|\|)/\n/g' <<<"$cmd")

exit 0
