#!/usr/bin/env bash
set -euo pipefail

: "${PGPASSWORD:?Test migration-role password is required}"
if [[ "${PGHOST:-}" != "127.0.0.1" || "${PGPORT:-}" != "5432" || "${PGDATABASE:-}" != "riceflow_test" || "${PGUSER:-}" != "riceflow_test_migrator" ]]; then
    echo "Refusing to prepare fixtures on an unexpected PostgreSQL target." >&2
    exit 2
fi

# This synthetic password is a fixture value, never an operational credential.
fixture_hash="$(php -r 'echo password_hash("fictional-only-test-password", PASSWORD_BCRYPT, ["cost" => 4]);')"
export RICEFLOW_CI_FIXTURE_PASSWORD_HASH="$fixture_hash"
psql -X -v ON_ERROR_STOP=1 <<'SQL'
\getenv fixture_hash RICEFLOW_CI_FIXTURE_PASSWORD_HASH
BEGIN;
DO $$
BEGIN
    IF current_database() <> 'riceflow_test' OR session_user <> 'riceflow_test_migrator'
       OR host(inet_server_addr()) <> '127.0.0.1' OR inet_server_port() <> 5432 THEN
        RAISE EXCEPTION 'Unexpected CI fixture identity';
    END IF;
END $$;
INSERT INTO public.users (id, name, email, password, created_at, updated_at)
VALUES
 (910041, 'Fixture owner A', 'fixture-owner-a@riceflow.test', :'fixture_hash', now(), now()),
 (910042, 'Fixture owner B', 'fixture-owner-b@riceflow.test', :'fixture_hash', now(), now()),
 (910043, 'Fixture shared user', 'fixture-shared@riceflow.test', :'fixture_hash', now(), now()),
 (910044, 'Fixture buyer', 'fixture-buyer@riceflow.test', :'fixture_hash', now(), now()),
 (910045, 'Fixture revoked user', 'fixture-revoked@riceflow.test', :'fixture_hash', now(), now()),
 (910046, 'Fixture unrelated user', 'fixture-unrelated@riceflow.test', :'fixture_hash', now(), now())
ON CONFLICT (email) DO NOTHING;
INSERT INTO public.businesses (id, name, handle, timezone, is_demo, created_at, updated_at)
VALUES (910001, 'Fixture Rice A', 'rf-ci-fixture-a', 'Asia/Manila', true, now(), now()),
       (910002, 'Fixture Rice B', 'rf-ci-fixture-b', 'Asia/Manila', true, now(), now());
INSERT INTO public.business_memberships (business_id, user_id, role)
SELECT b.id, u.id, x.role FROM (VALUES
 ('rf-ci-fixture-a','fixture-owner-a@riceflow.test','owner'),
 ('rf-ci-fixture-b','fixture-owner-b@riceflow.test','owner'),
 ('rf-ci-fixture-a','fixture-shared@riceflow.test','staff'),
 ('rf-ci-fixture-b','fixture-shared@riceflow.test','customer'),
 ('rf-ci-fixture-a','fixture-buyer@riceflow.test','customer'),
 ('rf-ci-fixture-a','fixture-revoked@riceflow.test','owner')
) AS x(handle,email,role)
JOIN public.businesses b ON b.handle=x.handle
JOIN public.users u ON u.email=x.email
ON CONFLICT (business_id,user_id) DO NOTHING;
UPDATE public.business_memberships SET status='revoked', revoked_at=now()
WHERE business_id=(SELECT id FROM public.businesses WHERE handle='rf-ci-fixture-a')
  AND user_id=(SELECT id FROM public.users WHERE email='fixture-revoked@riceflow.test');
INSERT INTO public.branches (id,business_id,name,is_active,created_at,updated_at)
VALUES (910031,910001,'Fictional Branch A',true,now(),now()),(910032,910002,'Fictional Branch B',true,now(),now());
INSERT INTO public.suppliers (id,business_id,name,created_at,updated_at)
VALUES (910021,910001,'Fictional Supplier A',now(),now()),(910022,910002,'Fictional Supplier B',now(),now());
INSERT INTO public.products (id,business_id,name,sack_grams,price_centavos,physical_grams,reserved_grams,is_active,created_at,updated_at)
VALUES (910011,910001,'Workflow Jasmine A',25000,125000,0,0,true,now(),now()),
       (910012,910002,'Workflow Jasmine B',25000,125000,0,0,true,now(),now()),
       (910013,910001,'SameKey concurrency',25000,620000,25000,0,true,now(),now()),
       (910014,910002,'DistinctKeys concurrency',25000,650000,25000,0,true,now(),now());
INSERT INTO public.stock_movements (business_id, product_id, actor_id, supplier_id, kind, grams, total_centavos, unit_price_centavos, idempotency_key, request_hash, created_at, updated_at)
SELECT b.id, p.id, u.id, s.id, 'receipt', 25000, 100000, NULL, x.key::uuid, repeat('0', 64), now(), now()
FROM (VALUES ('rf-ci-fixture-a','SameKey concurrency','fixture-owner-a@riceflow.test','Fictional Supplier A','00000000-0000-4000-8000-0000000000a1'),
             ('rf-ci-fixture-b','DistinctKeys concurrency','fixture-owner-b@riceflow.test','Fictional Supplier B','00000000-0000-4000-8000-0000000000b1')) AS x(handle,product,email,supplier,key)
JOIN public.businesses b ON b.handle=x.handle
JOIN public.products p ON p.business_id=b.id AND p.name=x.product
JOIN public.users u ON u.email=x.email
JOIN public.suppliers s ON s.business_id=b.id AND s.name=x.supplier
ON CONFLICT (business_id,idempotency_key) DO NOTHING;
SELECT setval(pg_get_serial_sequence('public.businesses','id'), (SELECT max(id) FROM public.businesses));
SELECT setval(pg_get_serial_sequence('public.users','id'), (SELECT max(id) FROM public.users));
SELECT setval(pg_get_serial_sequence('public.suppliers','id'), (SELECT max(id) FROM public.suppliers));
SELECT setval(pg_get_serial_sequence('public.products','id'), (SELECT max(id) FROM public.products));
SELECT setval(pg_get_serial_sequence('public.branches','id'), (SELECT max(id) FROM public.branches));
COMMIT;
SQL
unset fixture_hash RICEFLOW_CI_FIXTURE_PASSWORD_HASH
