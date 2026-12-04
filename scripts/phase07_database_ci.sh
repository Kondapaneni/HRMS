#!/usr/bin/env bash
set -euo pipefail
# Isolated CI only: no production credentials or external services.
network="phase07-${GITHUB_RUN_ID:-local}-$$"
db="phase07-db-${GITHUB_RUN_ID:-local}-$$"
cleanup() { docker rm -f "$db" >/dev/null 2>&1 || true; docker network rm "$network" >/dev/null 2>&1 || true; }
trap cleanup EXIT
password="$(openssl rand -hex 24)"
docker network create "$network" >/dev/null
docker run -d --name "$db" --network "$network" -e POSTGRES_PASSWORD="$password" -e POSTGRES_DB=hrms_phase07 -v "$PWD/supabase/baseline:/baseline:ro" -v "$PWD/backend/tests/phase7_schema.sql:/phase7_schema.sql:ro" -v "$PWD/backend/tests/phase7_performance.sql:/phase7_performance.sql:ro" postgres:17 >/dev/null
for i in $(seq 1 60); do
  if docker exec "$db" pg_isready -U postgres -d hrms_phase07 >/dev/null 2>&1; then break; fi
  sleep 1
done
docker exec "$db" pg_isready -U postgres -d hrms_phase07
docker exec "$db" psql -X -v ON_ERROR_STOP=1 -U postgres -d hrms_phase07 -c 'CREATE ROLE anon NOLOGIN; CREATE ROLE authenticated NOLOGIN; CREATE ROLE service_role NOLOGIN BYPASSRLS;'
docker exec "$db" psql -X -v ON_ERROR_STOP=1 -U postgres -d hrms_phase07 -f /baseline/bootstrap.sql
docker exec "$db" psql -X -v ON_ERROR_STOP=1 -U postgres -d hrms_phase07 -f /phase7_schema.sql
docker exec "$db" psql -X -v ON_ERROR_STOP=1 -U postgres -d hrms_phase07 -f /phase7_performance.sql
docker run --rm --network "$network" --entrypoint php \
  -e PHASE07_ISOLATED_DATABASE=1 -e "PHASE07_TEST_DSN=pgsql:host=$db;port=5432;dbname=hrms_phase07;sslmode=disable" \
  -e PHASE07_TEST_USER=postgres -e "PHASE07_TEST_PASSWORD=$password" hrms-validation tests/phase7_native_prepares.php

# Phase 08 uses the same restored, disposable database; no live load.
docker run --rm --network "$network" --entrypoint php \
  -e PHASE07_ISOLATED_DATABASE=1 -e "PHASE07_TEST_DSN=pgsql:host=$db;port=5432;dbname=hrms_phase07;sslmode=disable" \
  -e PHASE07_TEST_USER=postgres -e "PHASE07_TEST_PASSWORD=$password" hrms-validation tests/phase8_performance.php

# Execute actual list routes with real isolated sessions and transaction-rolled fixtures.
docker run --rm --network "$network" --entrypoint php \
  -e PHASE07_ISOLATED_DATABASE=1 -e "PHASE07_TEST_DSN=pgsql:host=$db;port=5432;dbname=hrms_phase07;sslmode=disable" \
  -e PHASE07_TEST_USER=postgres -e "PHASE07_TEST_PASSWORD=$password" hrms-validation tests/phase8_list_routes.php
