<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schema `facialhub`: dados do FacialHub (leitores faciais) dentro do banco do
 * SIE. Só Postgres; no SQLite dos testes a migration não faz nada.
 *
 * Ids vindos do legado (SQL Server) são colunas simples, sem identity: a carga
 * insere o valor original e depois ajusta a sequência quando a coluna a tem.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('CREATE SCHEMA IF NOT EXISTS facialhub');

        DB::statement('
            CREATE TABLE facialhub.escola_legado (
                elg_esc_cod integer PRIMARY KEY,
                elg_esc_id  bigint NOT NULL UNIQUE REFERENCES public.edu_escola (esc_id)
            )');

        DB::statement('
            CREATE TABLE facialhub.conf_leitor (
                cle_id              integer PRIMARY KEY,
                cle_nome            varchar(100),
                cle_fl_ativo        boolean NOT NULL DEFAULT true,
                cle_fl_sensor_porta boolean,
                cle_fl_alarme_porta boolean,
                cle_fl_antipassback boolean,
                cle_fl_arrombamento boolean,
                cle_modo_operacao   integer,
                cle_serv_ip         varchar(100),
                cle_serv_porta      varchar(10),
                cle_serv_path       varchar(255),
                cle_fl_serv_https   boolean,
                cle_fl_ocultar_menu boolean,
                cle_serv_url_direta varchar(500)
            )');

        DB::statement('
            CREATE TABLE facialhub.zona_tempo (
                zon_id         integer PRIMARY KEY,
                zon_esc_id     bigint NULL REFERENCES public.edu_escola (esc_id),
                zon_indice     smallint,
                zon_nome       varchar(100) NOT NULL,
                zon_apelido    varchar(100),
                zon_fl_ativo   boolean NOT NULL DEFAULT true,
                zon_horarios   jsonb NOT NULL,
                zon_created_at timestamp,
                zon_updated_at timestamp
            )');

        DB::statement('
            CREATE TABLE facialhub.leitor (
                lei_id                integer PRIMARY KEY,
                lei_esc_id            bigint NOT NULL REFERENCES public.edu_escola (esc_id),
                lei_local             varchar(150),
                lei_identificador     integer,
                lei_num_patrimonio    varchar(50),
                lei_num_serie         varchar(50),
                lei_mac               varchar(17),
                lei_mac_wifi          varchar(17),
                lei_ip_local          varchar(15),
                lei_porta_serv        integer,
                lei_tipo_conexao      varchar(20),
                lei_user_admin        varchar(50),
                lei_senha_admin       varchar(100),
                lei_cle_id            integer REFERENCES facialhub.conf_leitor (cle_id),
                lei_zon_id            integer REFERENCES facialhub.zona_tempo (zon_id),
                lei_ordem             integer,
                lei_registro_id       varchar(100),
                lei_registro_original varchar(500),
                lei_created_at        timestamp,
                lei_updated_at        timestamp,
                lei_deleted_at        timestamp
            )');

        DB::statement('
            CREATE TABLE facialhub.usuario (
                usu_id          integer PRIMARY KEY,
                usu_aln_id      bigint NOT NULL REFERENCES public.edu_aluno (aln_id),
                usu_esc_id      bigint NOT NULL REFERENCES public.edu_escola (esc_id),
                usu_card_name   varchar(32),
                usu_fl_admin    boolean NOT NULL DEFAULT false,
                usu_fl_aluno    boolean NOT NULL DEFAULT true,
                usu_fl_sync     boolean NOT NULL DEFAULT false,
                usu_foto_path   varchar(500),
                usu_foto_hash   char(32),
                usu_foto_bytes  integer,
                usu_foto_width  integer,
                usu_foto_height integer,
                usu_foto_origem text NULL,
                CONSTRAINT usuario_aluno_escola_uk UNIQUE (usu_aln_id, usu_esc_id)
            )');

        DB::statement("
            CREATE TABLE facialhub.usuario_leitor_sync (
                uls_usu_id     integer NOT NULL REFERENCES facialhub.usuario (usu_id),
                uls_lei_id     integer NOT NULL REFERENCES facialhub.leitor (lei_id),
                uls_status     varchar(20) NOT NULL CHECK (uls_status IN ('ok', 'falha', 'pending_offline')),
                uls_motivo     text,
                uls_updated_at timestamp,
                PRIMARY KEY (uls_usu_id, uls_lei_id)
            )");

        DB::statement('
            CREATE TABLE facialhub.leitor_ip (
                lip_lei_id     integer NOT NULL REFERENCES facialhub.leitor (lei_id),
                lip_ip         varchar(15) NOT NULL,
                lip_dt_primeiro timestamp,
                lip_dt_ultimo   timestamp,
                lip_passagens  integer NOT NULL DEFAULT 0,
                PRIMARY KEY (lip_lei_id, lip_ip)
            )');

        // Sem FK de propósito: o log guarda passagens de usuário/leitor/escola
        // que não existem (mais) no cadastro.
        DB::statement('
            CREATE TABLE facialhub.log (
                log_id        bigint PRIMARY KEY GENERATED BY DEFAULT AS IDENTITY,
                log_dt        timestamp,
                log_dt_envio  timestamp,
                log_fl_status boolean,
                log_usu_id    integer,
                log_lei_id    integer,
                log_esc_id    bigint,
                log_path_json varchar(500),
                log_path_foto varchar(500)
            )');
        DB::statement('CREATE INDEX log_esc_dt_idx ON facialhub.log (log_esc_id, log_dt)');
        DB::statement('CREATE INDEX log_usu_dt_idx ON facialhub.log (log_usu_id, log_dt)');

        DB::statement('
            CREATE TABLE facialhub.configurador (
                cfd_id                   integer PRIMARY KEY,
                cfd_versao               varchar(20),
                cfd_dt_ult_att           timestamp,
                cfd_path_download        varchar(500),
                cfd_token_dias_exp       integer,
                cfd_secret_key           varchar(255),
                cfd_bridge_url           varchar(500),
                cfd_path_download_v2     varchar(500),
                cfd_bridge_versao        varchar(20),
                cfd_bridge_path_download varchar(500),
                cfd_bridge_dt_ult_att    timestamp
            )');

        DB::statement('
            CREATE TABLE facialhub.rotina_frequencia (
                rfr_id       integer PRIMARY KEY GENERATED BY DEFAULT AS IDENTITY,
                rfr_esc_id   bigint NOT NULL UNIQUE REFERENCES public.edu_escola (esc_id),
                rfr_fl_ativo boolean NOT NULL DEFAULT true
            )');

        DB::unprepared(<<<'SQL'
DO $$
BEGIN
    IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'facialhub_app') THEN
        GRANT USAGE ON SCHEMA facialhub TO facialhub_app;
        GRANT ALL ON ALL TABLES IN SCHEMA facialhub TO facialhub_app;
        GRANT ALL ON ALL SEQUENCES IN SCHEMA facialhub TO facialhub_app;
        ALTER DEFAULT PRIVILEGES IN SCHEMA facialhub GRANT ALL ON TABLES TO facialhub_app;
        ALTER DEFAULT PRIVILEGES IN SCHEMA facialhub GRANT ALL ON SEQUENCES TO facialhub_app;
        GRANT USAGE ON SCHEMA public TO facialhub_app;
        GRANT SELECT ON public.users, public.user_roles, public.edu_aluno, public.edu_turma_aluno,
            public.edu_turma, public.edu_escola, public.cfg_ano_letivo,
            public.edu_funcionario_admissao, public.edu_funcionario_lotacao TO facialhub_app;
    ELSE
        RAISE NOTICE 'role facialhub_app nao existe: GRANTs do schema facialhub ignorados';
    END IF;
END $$;
SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP SCHEMA IF EXISTS facialhub CASCADE');
    }
};
