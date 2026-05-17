#!/usr/bin/env bash
# Ejecuta la suite con cobertura usando un PHP con driver pcov.
#
# El PHP de Herd no trae driver de cobertura. En local usamos el PHP de
# Homebrew (8.5) + pcov (tap shivammathur/extensions). En CI basta con que
# `php` ya tenga pcov o xdebug cargado.
#
# Uso:
#   scripts/coverage.sh                 # informe de texto + clover + html
#   COVERAGE_MIN=85 scripts/coverage.sh # falla si la cobertura de líneas < 85%
set -euo pipefail

cd "$(dirname "$0")/.."

# Resolver un PHP con pcov.
PHP_BIN="${PHP_BIN:-}"
if [[ -z "$PHP_BIN" ]]; then
  if [[ -x /opt/homebrew/opt/php/bin/php ]]; then
    PHP_BIN=/opt/homebrew/opt/php/bin/php
  else
    PHP_BIN=php
  fi
fi

if ! "$PHP_BIN" -m | grep -iE 'pcov|xdebug' >/dev/null; then
  echo "ERROR: $PHP_BIN no tiene pcov ni xdebug; no se puede medir cobertura." >&2
  echo "Instala:  brew install php shivammathur/extensions/pcov@8.5" >&2
  exit 1
fi

mkdir -p coverage

set +e
"$PHP_BIN" -d pcov.enabled=1 -d memory_limit=-1 vendor/bin/phpunit \
  --coverage-text=coverage/summary.txt \
  --coverage-clover=coverage/clover.xml \
  --coverage-html=coverage/html \
  "$@"
status=$?
set -e

tail -n 12 coverage/summary.txt | sed 's/\x1b\[[0-9;]*m//g'

if [[ -n "${COVERAGE_MIN:-}" ]]; then
  pct=$("$PHP_BIN" -r '
    $d=new DOMDocument(); $d->load("coverage/clover.xml");
    $m=(new DOMXPath($d))->query("//project/metrics")->item(0);
    $s=(int)$m->getAttribute("statements"); $c=(int)$m->getAttribute("coveredstatements");
    echo $s? round($c*100/$s,2):100;
  ')
  echo "Cobertura de líneas: ${pct}% (mínimo exigido: ${COVERAGE_MIN}%)"
  awk -v p="$pct" -v min="$COVERAGE_MIN" 'BEGIN{exit !(p+0 >= min+0)}' || {
    echo "ERROR: cobertura ${pct}% por debajo del mínimo ${COVERAGE_MIN}%." >&2
    exit 1
  }
fi

exit $status
