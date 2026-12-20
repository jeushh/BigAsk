#!/usr/bin/env bash
set -euo pipefail

: "${PGPASSWORD:?Administrative CI password is required}"
: "${GITHUB_OUTPUT:?This provisioning script is intended for GitHub Actions}"

if [[ "${PGHOST:-}" != "127.0.0.1" || "${PGPORT:-}" != "5432" || "${PGDATABASE:-}" != "postgres" || "${PGUSER:-}" != "riceflow_ci_admin" ]]; then
    echo "Refusing to provision an unexpected PostgreSQL target." >&2
    exit 2
fi

migrator_password="$(openssl rand -hex 32)"
printf '::add-mask::%s\n' "$migrator_password"
runtime_password="$(openssl rand -hex 32)"
printf '::add-mask::%s\n' "$runtime_password"
export RICEFLOW_CI_MIGRATOR_PASSWORD="$migrator_password" RICEFLOW_CI_RUNTIME_PASSWORD="$runtime_password"

psql -X -v ON_ERROR_STOP=1 <<'SQL'
\getenv migrator_password RICEFLOW_CI_MIGRATOR_PASSWORD
\getenv runtime_password RICEFLOW_CI_RUNTIME_PASSWORD
DO $$
BEGIN
    IF current_database() <> 'postgres' OR session_user <> 'riceflow_ci_admin'
       OR host(inet_server_addr()) <> '127.0.0.1' OR inet_server_port() <> 5432 THEN
        RAISE EXCEPTION 'Unexpected CI bootstrap database identity';
    END IF;
END $$;
SELECT format('CREATE ROLE riceflow_test_migrator LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT PASSWORD %L', :'migrator_password') \gexec
SELECT format('CREATE ROLE riceflow_test_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT PASSWORD %L', :'runtime_password') \gexec
CREATE DATABASE riceflow_test OWNER riceflow_test_migrator;
SQL

psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p 5432 -U riceflow_ci_admin -d riceflow_test <<'SQL'
DO $$
BEGIN
    IF current_database() <> 'riceflow_test' OR session_user <> 'riceflow_ci_admin'
       OR host(inet_server_addr()) <> '127.0.0.1' OR inet_server_port() <> 5432 THEN
        RAISE EXCEPTION 'Unexpected CI database provisioning identity';
    END IF;
END $$;
REVOKE ALL ON DATABASE riceflow_test FROM PUBLIC;
GRANT CONNECT ON DATABASE riceflow_test TO riceflow_test_app;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE, CREATE ON SCHEMA public TO riceflow_test_migrator;
GRANT USAGE ON SCHEMA public TO riceflow_test_app;
SQL

{
    printf 'runtime_password=%s\n' "$runtime_password"
    printf 'migration_password=%s\n' "$migrator_password"
} >> "$GITHUB_OUTPUT"
unset migrator_password runtime_password RICEFLOW_CI_MIGRATOR_PASSWORD RICEFLOW_CI_RUNTIME_PASSWORD
