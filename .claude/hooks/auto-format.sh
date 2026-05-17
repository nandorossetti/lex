#!/usr/bin/env bash
# PostToolUse hook: formatea el fichero editado con Pint (PHP) o Prettier+ESLint (front).
# Nunca bloquea: si un formateador falla, se ignora y se devuelve exit 0.
set -uo pipefail

input=$(cat)
file=$(printf '%s' "$input" | jq -r '.tool_input.file_path // .tool_input.path // empty')

[ -z "${file:-}" ] && exit 0
[ ! -f "$file" ] && exit 0

cd "${CLAUDE_PROJECT_DIR:-.}" 2>/dev/null || exit 0

case "$file" in
  *.php)
    [ -x vendor/bin/pint ] && vendor/bin/pint "$file" >/dev/null 2>&1 || true
    ;;
  *.ts|*.tsx|*.js|*.jsx|*.mjs|*.cjs|*.css)
    npx --no-install prettier --write "$file" >/dev/null 2>&1 || true
    npx --no-install eslint --fix "$file" >/dev/null 2>&1 || true
    ;;
esac

exit 0
