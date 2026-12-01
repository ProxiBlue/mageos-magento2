#!/usr/bin/env bash
# Count the queries in var/debug/db.log, and those whose call stack has ProductIdentitiesExtender.
log=${1:-var/debug/db.log}
echo "queries: $(grep -c '^SQL: ' "$log")"
awk 'BEGIN{RS="\n## "} /SQL: / && /ProductIdentitiesExtender/ {n++} END{print "from ProductIdentitiesExtender:", n+0}' "$log"
