<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS sp_tetapkan_unit_hilang');

        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE sp_tetapkan_unit_hilang(
                IN p_loan_unit_id BIGINT UNSIGNED,
                IN p_actor_id BIGINT UNSIGNED,
                IN p_reason TEXT,
                IN p_now DATETIME
            )
            BEGIN
                DECLARE v_record_found BOOLEAN DEFAULT TRUE;
                DECLARE v_loan_id BIGINT UNSIGNED DEFAULT NULL;
                DECLARE v_asset_unit_id BIGINT UNSIGNED DEFAULT NULL;
                DECLARE v_loan_status VARCHAR(32);
                DECLARE v_loan_unit_status VARCHAR(24);
                DECLARE v_asset_unit_status VARCHAR(16);
                DECLARE v_inventory_code VARCHAR(30);
                DECLARE v_actor_active BOOLEAN DEFAULT FALSE;

                DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_record_found = FALSE;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    ROLLBACK;
                    RESIGNAL;
                END;

                IF p_reason IS NULL OR CHAR_LENGTH(TRIM(p_reason)) = 0 OR CHAR_LENGTH(p_reason) > 1000 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Alasan kehilangan wajib diisi dan maksimal 1000 karakter.';
                END IF;

                START TRANSACTION;

                SELECT loan_items.loan_id
                INTO v_loan_id
                FROM loan_units
                INNER JOIN loan_items ON loan_items.id = loan_units.loan_item_id
                WHERE loan_units.id = p_loan_unit_id;

                IF NOT v_record_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Unit peminjaman tidak ditemukan.';
                END IF;

                SET v_record_found = TRUE;
                SELECT status
                INTO v_loan_status
                FROM loans
                WHERE id = v_loan_id
                FOR UPDATE;

                IF NOT v_record_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Peminjaman tidak ditemukan.';
                END IF;

                SET v_record_found = TRUE;
                SELECT asset_unit_id, status
                INTO v_asset_unit_id, v_loan_unit_status
                FROM loan_units
                WHERE id = p_loan_unit_id
                FOR UPDATE;

                IF NOT v_record_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Unit peminjaman tidak ditemukan.';
                END IF;

                SET v_record_found = TRUE;
                SELECT status, inventory_code
                INTO v_asset_unit_status, v_inventory_code
                FROM asset_units
                WHERE id = v_asset_unit_id
                FOR UPDATE;

                IF NOT v_record_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Unit inventaris tidak ditemukan.';
                END IF;

                SELECT EXISTS (
                    SELECT 1
                    FROM users
                    WHERE id = p_actor_id
                      AND role IN ('admin', 'petugas')
                      AND status = 'aktif'
                )
                INTO v_actor_active;

                IF NOT v_actor_active THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Aktor bukan Admin atau Petugas aktif.';
                END IF;

                IF v_loan_status NOT IN ('dipinjam', 'sebagian_dikembalikan', 'perlu_penyelesaian')
                   OR v_loan_unit_status <> 'dipinjam'
                   OR v_asset_unit_status <> 'dipinjam' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Hanya unit yang masih dipinjam dapat ditetapkan hilang.';
                END IF;

                UPDATE loan_units
                SET status = 'hilang',
                    updated_at = p_now
                WHERE id = p_loan_unit_id;

                UPDATE asset_units
                SET `condition` = 'hilang',
                    status = 'nonaktif',
                    updated_at = p_now
                WHERE id = v_asset_unit_id;

                UPDATE loans
                SET status = 'perlu_penyelesaian',
                    updated_at = p_now
                WHERE id = v_loan_id;

                INSERT INTO activity_logs (
                    actor_id,
                    action,
                    entity_type,
                    entity_id,
                    description,
                    occurred_at,
                    created_at,
                    updated_at
                ) VALUES (
                    p_actor_id,
                    'unit.lost',
                    'LoanUnit',
                    p_loan_unit_id,
                    CONCAT('Unit ', v_inventory_code, ' dinyatakan hilang dari peminjaman #', v_loan_id, '. Alasan: ', TRIM(p_reason)),
                    p_now,
                    p_now,
                    p_now
                );

                COMMIT;
            END
            SQL);
    }

    public function down(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared('DROP PROCEDURE IF EXISTS sp_tetapkan_unit_hilang');
    }
};
