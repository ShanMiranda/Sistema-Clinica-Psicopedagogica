<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Protección de la cuenta Root en la base de datos (no depende solo del código de la aplicación):
 *
 *  1. Solo una cuenta puede tener el rol «root», y esa cuenta no puede tener ningún otro rol.
 *  2. Los permisos «sistema.*» solo se asignan al rol «root», y el rol «root» solo recibe permisos «sistema.*».
 *  3. La cuenta Root no se puede borrar, ni perder el rol, ni cambiar de estado, salvo desde los comandos
 *     de consola (clinica:root-recuperar), que activan la variable de transacción clinica.root_cli.
 *  4. El rol «root» no se puede borrar ni cambiar de clave.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION root_cli_activo() RETURNS boolean AS $$
                SELECT coalesce(current_setting('clinica.root_cli', true), '') = 'on';
            $$ LANGUAGE sql STABLE;

            CREATE OR REPLACE FUNCTION proteger_rol_usuario_root() RETURNS trigger AS $$
            DECLARE
                clave_rol text;
                rol_root smallint;
            BEGIN
                SELECT id INTO rol_root FROM roles WHERE clave = 'root';
                IF TG_OP = 'DELETE' THEN
                    IF OLD.rol_id = rol_root AND NOT root_cli_activo() THEN
                        RAISE EXCEPTION 'La cuenta Root no puede perder su rol.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN OLD;
                END IF;

                SELECT clave INTO clave_rol FROM roles WHERE id = NEW.rol_id;
                IF clave_rol = 'root' THEN
                    IF EXISTS (SELECT 1 FROM rol_usuario WHERE rol_id = NEW.rol_id AND usuario_id <> NEW.usuario_id) THEN
                        RAISE EXCEPTION 'Solo puede existir una cuenta Root.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF EXISTS (SELECT 1 FROM rol_usuario WHERE usuario_id = NEW.usuario_id AND rol_id <> NEW.rol_id) THEN
                        RAISE EXCEPTION 'La cuenta Root no puede tener otros roles.' USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF rol_root IS NOT NULL AND EXISTS (SELECT 1 FROM rol_usuario WHERE usuario_id = NEW.usuario_id AND rol_id = rol_root) THEN
                    RAISE EXCEPTION 'La cuenta Root no puede tener otros roles.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND OLD.rol_id = rol_root AND NEW.rol_id <> rol_root AND NOT root_cli_activo() THEN
                    RAISE EXCEPTION 'La cuenta Root no puede perder su rol.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_rol_usuario_root BEFORE INSERT OR UPDATE OR DELETE ON rol_usuario
                FOR EACH ROW EXECUTE FUNCTION proteger_rol_usuario_root();

            CREATE OR REPLACE FUNCTION proteger_permisos_sistema() RETURNS trigger AS $$
            DECLARE
                clave_rol text;
                clave_permiso text;
            BEGIN
                SELECT clave INTO clave_rol FROM roles WHERE id = NEW.rol_id;
                SELECT clave INTO clave_permiso FROM permisos WHERE id = NEW.permiso_id;
                IF clave_permiso LIKE 'sistema.%' AND clave_rol <> 'root' THEN
                    RAISE EXCEPTION 'Los permisos técnicos (sistema.*) solo pertenecen al rol Root.' USING ERRCODE = 'check_violation';
                END IF;
                IF clave_rol = 'root' AND clave_permiso NOT LIKE 'sistema.%' THEN
                    RAISE EXCEPTION 'El rol Root solo tiene permisos técnicos (sistema.*).' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_rol_permiso_sistema BEFORE INSERT OR UPDATE ON rol_permiso
                FOR EACH ROW EXECUTE FUNCTION proteger_permisos_sistema();

            CREATE OR REPLACE FUNCTION proteger_usuario_root() RETURNS trigger AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM rol_usuario ru JOIN roles r ON r.id = ru.rol_id WHERE ru.usuario_id = OLD.id AND r.clave = 'root') THEN
                    IF TG_OP = 'DELETE' THEN
                        RAISE EXCEPTION 'La cuenta Root no se puede eliminar.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.estado IS DISTINCT FROM OLD.estado AND NOT root_cli_activo() THEN
                        RAISE EXCEPTION 'El estado de la cuenta Root solo se cambia desde la consola del servidor.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_usuario_root BEFORE UPDATE OF estado OR DELETE ON usuarios
                FOR EACH ROW EXECUTE FUNCTION proteger_usuario_root();

            CREATE OR REPLACE FUNCTION proteger_rol_root() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' AND OLD.clave = 'root' THEN
                    RAISE EXCEPTION 'El rol Root no se puede eliminar.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'UPDATE' AND (OLD.clave = 'root' OR NEW.clave = 'root') AND OLD.clave IS DISTINCT FROM NEW.clave THEN
                    RAISE EXCEPTION 'La clave del rol Root no se puede cambiar.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_rol_root BEFORE UPDATE OR DELETE ON roles
                FOR EACH ROW EXECUTE FUNCTION proteger_rol_root();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS trg_rol_root ON roles;
            DROP TRIGGER IF EXISTS trg_usuario_root ON usuarios;
            DROP TRIGGER IF EXISTS trg_rol_permiso_sistema ON rol_permiso;
            DROP TRIGGER IF EXISTS trg_rol_usuario_root ON rol_usuario;
            DROP FUNCTION IF EXISTS proteger_rol_root();
            DROP FUNCTION IF EXISTS proteger_usuario_root();
            DROP FUNCTION IF EXISTS proteger_permisos_sistema();
            DROP FUNCTION IF EXISTS proteger_rol_usuario_root();
            DROP FUNCTION IF EXISTS root_cli_activo();
        SQL);
    }
};
