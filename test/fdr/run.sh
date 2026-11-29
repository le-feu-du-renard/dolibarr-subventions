#!/usr/bin/env bash
# Every test of the fork le-feu-du-renard, in a running Dolibarr container
# where the modules Subventions and API are enabled (never a production:
# the tests write, in transactions rolled back).
#
#   test/fdr/run.sh <container> [docker options, e.g. --context desktop-linux]
set -euo pipefail
container=${1:?"usage: $0 <container> [docker options]"}
shift
here=$(cd "$(dirname "$0")" && pwd)
status=0
for test in static overview spotted api dispositif depot; do
  printf '== %s\n' "$test"
  docker "$@" exec -i -u www-data "$container" php < "$here/${test}_test.php" | grep -v '^ok ' || status=1
done
exit $status
