#!/usr/bin/env bash
# PreToolUse hook: bloquea la edición de ficheros de entorno con posibles secretos.
# CLAUDE.md §12.3 prohíbe tocar .env reales. .env.example está versionado y SÍ se puede editar.
set -uo pipefail

input=$(cat)
file=$(printf '%s' "$input" | jq -r '.tool_input.file_path // .tool_input.path // empty')

[ -z "${file:-}" ] && exit 0

base=$(basename "$file")

# Permitir explícitamente plantillas versionadas sin secretos.
case "$base" in
  .env.example|.env.testing.example|*.env.example)
    exit 0
    ;;
esac

case "$base" in
  .env|.env.*|*.env)
    echo "Bloqueado: edición de fichero de entorno con posibles secretos ($file)." >&2
    echo "CLAUDE.md §12.3 prohíbe tocar .env reales. Edita .env.example si necesitas documentar variables." >&2
    exit 2
    ;;
esac

exit 0
