<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $identity = DB::selectOne('SELECT current_database() AS db, current_user AS active, session_user AS login');
        $db = $identity->db;
        if (! in_array($db, ['riceflow_test', 'riceflow_dev'], true) || $identity->active !== $db.'_migrator' || $identity->login !== $db.'_migrator') {
            throw new RuntimeException('Unexpected token migration identity');
        }
        $sql = <<<'SQL'
DO $$ BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_catalog.pg_class WHERE oid = 'public.personal_access_tokens'::regclass AND relrowsecurity AND relowner = current_user::regrole)
       OR NOT EXISTS (SELECT 1 FROM pg_catalog.pg_namespace WHERE nspname = 'riceflow_private' AND nspowner = '__OWNER__'::regrole)
       OR has_any_column_privilege('__APP__', 'public.personal_access_tokens', 'SELECT') THEN
        RAISE EXCEPTION 'Token security prerequisites not satisfied';
    END IF;
END $$;
GRANT INSERT (tokenable_type, tokenable_id, name, token, abilities, expires_at, created_at, updated_at), UPDATE (last_used_at), DELETE ON public.personal_access_tokens TO __OWNER__;
GRANT USAGE ON SEQUENCE public.personal_access_tokens_id_seq TO __OWNER__;
REVOKE INSERT, UPDATE, DELETE ON public.personal_access_tokens FROM __APP__;
SET LOCAL ROLE __OWNER__;
CREATE FUNCTION riceflow_private.issue_personal_token(p_name text, p_hash text)
RETURNS bigint LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE actor bigint := riceflow_private.context_actor(); result bigint;
BEGIN
    IF actor IS NULL OR riceflow_private.context_matches(actor, NULL, 'actor') IS NOT TRUE
       OR p_name IS NULL OR length(p_name) NOT BETWEEN 1 AND 100 OR p_hash IS NULL OR p_hash !~ '^[a-f0-9]{64}$' THEN
        RAISE EXCEPTION 'Invalid token issuance context' USING ERRCODE = '42501';
    END IF;
    INSERT INTO public.personal_access_tokens (tokenable_type, tokenable_id, name, token, abilities, expires_at, created_at, updated_at)
    VALUES ('App\Models\User', actor, p_name, p_hash, '["*"]', statement_timestamp() + interval '7 days', statement_timestamp(), statement_timestamp()) RETURNING id INTO result;
    RETURN result;
END $$;
CREATE FUNCTION riceflow_private.touch_personal_token(p_id bigint)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE actor bigint := riceflow_private.context_actor();
BEGIN
    IF actor IS NULL OR riceflow_private.context_matches(actor, NULL, 'actor') IS NOT TRUE THEN
        RAISE EXCEPTION 'Invalid token context' USING ERRCODE = '42501';
    END IF;
    UPDATE public.personal_access_tokens SET last_used_at = statement_timestamp()
    WHERE id = p_id AND tokenable_type = 'App\Models\User' AND tokenable_id = actor AND expires_at > statement_timestamp();
    RETURN FOUND;
END $$;
CREATE FUNCTION riceflow_private.revoke_personal_token(p_id bigint)
RETURNS boolean LANGUAGE plpgsql VOLATILE SECURITY DEFINER
SET search_path = pg_catalog, pg_temp
AS $$
DECLARE actor bigint := riceflow_private.context_actor();
BEGIN
    IF actor IS NULL OR riceflow_private.context_matches(actor, NULL, 'actor') IS NOT TRUE THEN
        RAISE EXCEPTION 'Invalid token context' USING ERRCODE = '42501';
    END IF;
    DELETE FROM public.personal_access_tokens WHERE id = p_id AND tokenable_type = 'App\Models\User' AND tokenable_id = actor;
    RETURN FOUND;
END $$;
REVOKE ALL ON FUNCTION riceflow_private.issue_personal_token(text,text), riceflow_private.touch_personal_token(bigint), riceflow_private.revoke_personal_token(bigint) FROM PUBLIC, __AUTH__;
GRANT EXECUTE ON FUNCTION riceflow_private.issue_personal_token(text,text), riceflow_private.touch_personal_token(bigint), riceflow_private.revoke_personal_token(bigint) TO __APP__;
RESET ROLE;
SQL;
        DB::unprepared(strtr($sql, ['__OWNER__' => $db.'_rls_owner', '__APP__' => $db.'_app', '__AUTH__' => $db.'_auth']));
    }

    public function down(): void
    {
        throw new RuntimeException('Token security migration requires a reviewed forward correction; automatic rollback refused.');
    }
};
