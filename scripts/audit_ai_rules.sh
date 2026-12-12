#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
for guide in docs/BLUEPRINT.md docs/MAINTENANCE.md; do
    test -s "$guide"
    grep -Fq "$guide" AGENTS.md
    printf 'OK %s\n' "$guide"
done
