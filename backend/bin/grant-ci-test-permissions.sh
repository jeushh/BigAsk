#!/usr/bin/env bash
set -euo pipefail

: "${PGPASSWORD:?Migration-role CI password is required}"
if [[ "${PGHOST:-}" != "127.0.0.1" || "${PGPORT:-}" != "5432" || "${PGDATABASE:-}" != "riceflow_test" || "${PGUSER:-}" != "riceflow_test_migrator" ]]; then
    echo "Refusing to grant privileges on an unexpected PostgreSQL target." >&2
    exit 2
fi

psql -X -v ON_ERROR_STOP=1 <<'SQL'
BEGIN;
DO $$
DECLARE
    migration_owner name;
BEGIN
    IF current_database() <> 'riceflow_test' OR session_user <> 'riceflow_test_migrator'
       OR host(inet_server_addr()) <> '127.0.0.1' OR inet_server_port() <> 5432 THEN
        RAISE EXCEPTION 'Unexpected CI permission setup identity';
    END IF;
    SELECT pg_get_userbyid(datdba)::name INTO migration_owner
    FROM pg_database WHERE datname = current_database();
    IF migration_owner <> 'riceflow_test_migrator' THEN
        RAISE EXCEPTION 'Test database is not owned by the migration role';
    END IF;
END $$;

GRANT SELECT, INSERT, DELETE ON TABLE public.users TO riceflow_test_app;
GRANT UPDATE (remember_token) ON TABLE public.users TO riceflow_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.businesses TO riceflow_test_app;
GRANT SELECT, INSERT, DELETE ON TABLE public.business_memberships TO riceflow_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.products TO riceflow_test_app;
GRANT SELECT, INSERT, DELETE ON TABLE public.suppliers TO riceflow_test_app;
GRANT SELECT, INSERT, DELETE ON TABLE public.stock_movements TO riceflow_test_app;
GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE public.personal_access_tokens TO riceflow_test_app;

DO $$
DECLARE
    table_name text;
    sequence_name text;
BEGIN
    FOREACH table_name IN ARRAY ARRAY[
        'users', 'businesses', 'business_memberships', 'products',
        'suppliers', 'stock_movements', 'personal_access_tokens'
    ] LOOP
        sequence_name := pg_get_serial_sequence(format('public.%I', table_name), 'id');
        IF sequence_name IS NULL THEN
            RAISE EXCEPTION 'Expected id sequence missing for public.%', table_name;
        END IF;
        EXECUTE format('GRANT USAGE ON SEQUENCE %s TO riceflow_test_app', sequence_name);
    END LOOP;
END $$;
COMMIT;
SQL
