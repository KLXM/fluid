#!/usr/bin/env bash
# Runs the core's PHPStan rule against translations escaped twice (EscapedTranslationAsTextRule, core #6854) over the
# installed KLXM packages – one package at a time (memory). Uses the core's dev tools in the local container.
#
#   tools/smoke/phpstan.sh [container] [packages…]
set -u
C=${1:-redaxo-redaxo6-web}
shift || true
ROOT=/var/www/html
PKGS=${*:-$(docker exec "$C" sh -c "ls $ROOT/vendor/klxm")}
docker exec "$C" sh -c "test -f $ROOT/.tools/phpstan/Rule/EscapedTranslationAsTextRule.php" || { echo "Core without EscapedTranslationAsTextRule"; exit 2; }
found=0
for p in $PKGS; do
  docker exec "$C" sh -c "cat > /tmp/smoke-phpstan.neon <<NEON
rules:
    - Redaxo\\PHPStan\\Rule\\EscapedTranslationAsTextRule
parameters:
    level: 0
    tmpDir: /tmp/smoke-phpstan
    paths:
        - $ROOT/vendor/klxm/$p
    excludePaths:
        analyseAndScan:
            - $ROOT/vendor/klxm/$p/vendor/*
            - $ROOT/vendor/klxm/$p/tests/*
            - $ROOT/vendor/klxm/$p/node_modules/*
            - $ROOT/vendor/klxm/$p/assets/*
            - $ROOT/vendor/klxm/$p/tools/*
NEON"
  out=$(docker exec "$C" sh -c "cd $ROOT && php vendor/bin/phpstan analyse -c /tmp/smoke-phpstan.neon --no-progress --memory-limit=6G --error-format=raw 2>&1" | grep -i "escaped translation\|escaped twice")
  if [ -n "$out" ]; then echo "$out" | sed "s#$ROOT/vendor/klxm/##"; found=1; fi
done
[ $found = 0 ] && echo "No translations escaped twice."
exit $found
