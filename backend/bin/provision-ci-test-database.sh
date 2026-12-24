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
auth_password="$(openssl rand -hex 32)"
printf '::add-mask::%s\n' "$auth_password"
tenant_context_key="$(openssl rand -hex 32)"
printf '::add-mask::%s\n' "$tenant_context_key"
export RICEFLOW_CI_MIGRATOR_PASSWORD="$migrator_password" RICEFLOW_CI_RUNTIME_PASSWORD="$runtime_password" RICEFLOW_CI_AUTH_PASSWORD="$auth_password" RICEFLOW_CI_TENANT_CONTEXT_KEY="$tenant_context_key"

psql -X -v ON_ERROR_STOP=1 <<'SQL'
\getenv migrator_password RICEFLOW_CI_MIGRATOR_PASSWORD
\getenv runtime_password RICEFLOW_CI_RUNTIME_PASSWORD
\getenv auth_password RICEFLOW_CI_AUTH_PASSWORD
DO $$
BEGIN
    IF current_database() <> 'postgres' OR session_user <> 'riceflow_ci_admin'
       OR host(inet_server_addr()) <> '127.0.0.1' OR inet_server_port() <> 5432 THEN
        RAISE EXCEPTION 'Unexpected CI bootstrap database identity';
    END IF;
    IF EXISTS (
        SELECT 1 FROM pg_roles
        WHERE rolname IN ('riceflow_test_migrator', 'riceflow_test_app', 'riceflow_test_auth', 'riceflow_test_rls_owner')
    ) OR EXISTS (SELECT 1 FROM pg_database WHERE datname = 'riceflow_test') THEN
        RAISE EXCEPTION 'CI target database or role identity already exists';
    END IF;
END $$;
SELECT format('CREATE ROLE riceflow_test_migrator LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT PASSWORD %L', :'migrator_password') \gexec
SELECT format('CREATE ROLE riceflow_test_app LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT PASSWORD %L', :'runtime_password') \gexec
SELECT format('CREATE ROLE riceflow_test_auth LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT PASSWORD %L', :'auth_password') \gexec
CREATE ROLE riceflow_test_rls_owner NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT;
GRANT riceflow_test_rls_owner TO riceflow_test_migrator WITH INHERIT FALSE, SET TRUE, ADMIN FALSE;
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
GRANT CONNECT ON DATABASE riceflow_test TO riceflow_test_auth;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE, CREATE ON SCHEMA public TO riceflow_test_migrator;
GRANT USAGE ON SCHEMA public TO riceflow_test_app;
GRANT USAGE ON SCHEMA public TO riceflow_test_auth;
CREATE SCHEMA riceflow_crypto AUTHORIZATION riceflow_test_rls_owner;
REVOKE ALL ON SCHEMA riceflow_crypto FROM PUBLIC;
SQL

psql -X -v ON_ERROR_STOP=1 -h 127.0.0.1 -p 5432 -U riceflow_ci_admin -d riceflow_test <<'SQL'
DO $$
BEGIN
    IF current_database() <> 'riceflow_test' OR session_user <> 'riceflow_ci_admin'
       OR host(inet_server_addr()) <> '127.0.0.1' OR inet_server_port() <> 5432 THEN
        RAISE EXCEPTION 'Unexpected CI extension provisioning identity';
    END IF;
END $$;
SELECT 'CREATE EXTENSION pgcrypto WITH SCHEMA riceflow_crypto'
WHERE NOT EXISTS (SELECT 1 FROM pg_extension WHERE extname = 'pgcrypto') \gexec
DO $$
BEGIN
    IF (SELECT nspname FROM pg_namespace WHERE oid = (SELECT extnamespace FROM pg_extension WHERE extname = 'pgcrypto')) <> 'riceflow_crypto' THEN
        RAISE EXCEPTION 'pgcrypto is installed outside the trusted extension schema';
    END IF;
END $$;
REVOKE EXECUTE ON ALL FUNCTIONS IN SCHEMA riceflow_crypto FROM PUBLIC;
GRANT USAGE ON SCHEMA riceflow_crypto TO riceflow_test_rls_owner;
GRANT EXECUTE ON FUNCTION riceflow_crypto.hmac(bytea, bytea, text) TO riceflow_test_rls_owner;
SQL

{
    printf 'runtime_password=%s\n' "$runtime_password"
    printf 'auth_password=%s\n' "$auth_password"
    printf 'migration_password=%s\n' "$migrator_password"
    printf 'tenant_context_key=%s\n' "$tenant_context_key"
    printf 'tenant_context_key_id=ci-ephemeral-1\n'
    printf 'tenant_context_audience=riceflow_test\n'
} >> "$GITHUB_OUTPUT"
unset migrator_password runtime_password auth_password tenant_context_key RICEFLOW_CI_MIGRATOR_PASSWORD RICEFLOW_CI_RUNTIME_PASSWORD RICEFLOW_CI_AUTH_PASSWORD RICEFLOW_CI_TENANT_CONTEXT_KEY
