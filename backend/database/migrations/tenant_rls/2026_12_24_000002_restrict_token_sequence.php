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
            throw new RuntimeException('Unexpected token sequence migration identity');
        }
        DB::unprepared(strtr(<<<'SQL'
REVOKE ALL ON SEQUENCE public.personal_access_tokens_id_seq FROM PUBLIC, __APP__, __AUTH__;
DO $$ BEGIN
    IF has_sequence_privilege('__APP__', 'public.personal_access_tokens_id_seq', 'USAGE, SELECT, UPDATE')
       OR has_sequence_privilege('__AUTH__', 'public.personal_access_tokens_id_seq', 'USAGE, SELECT, UPDATE')
       OR NOT has_sequence_privilege('__OWNER__', 'public.personal_access_tokens_id_seq', 'USAGE') THEN
        RAISE EXCEPTION 'Token sequence privilege boundary failed';
    END IF;
END $$;
SQL, ['__APP__' => $db.'_app', '__AUTH__' => $db.'_auth', '__OWNER__' => $db.'_rls_owner']));
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only security migration');
    }
};
