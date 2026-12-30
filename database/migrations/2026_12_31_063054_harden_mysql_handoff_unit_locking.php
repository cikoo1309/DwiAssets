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

        DB::unprepared('DROP PROCEDURE IF EXISTS sp_setujui_peminjaman');

        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE sp_setujui_peminjaman(
                IN p_loan_id BIGINT UNSIGNED,
                IN p_staff_id BIGINT UNSIGNED,
                IN p_tokens JSON,
                IN p_now DATETIME
            )
            main: BEGIN
                DECLARE v_loan_status VARCHAR(32);
                DECLARE v_requested_at DATETIME;
                DECLARE v_due_date DATE;
                DECLARE v_loan_found BOOLEAN DEFAULT TRUE;
                DECLARE v_token_count INT UNSIGNED DEFAULT 0;
                DECLARE v_distinct_token_count INT UNSIGNED DEFAULT 0;
                DECLARE v_found_unit_count INT UNSIGNED DEFAULT 0;
                DECLARE v_invalid_unit_count INT UNSIGNED DEFAULT 0;
                DECLARE v_mismatched_asset_count INT UNSIGNED DEFAULT 0;
                DECLARE v_extra_asset_count INT UNSIGNED DEFAULT 0;
                DECLARE v_index INT UNSIGNED DEFAULT 0;
                DECLARE v_current_token VARCHAR(64);
                DECLARE v_current_unit_status VARCHAR(16);
                DECLARE v_current_condition VARCHAR(16);
                DECLARE v_asset_active BOOLEAN;
                DECLARE v_category_active BOOLEAN;

                DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_loan_found = FALSE;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    DROP TEMPORARY TABLE IF EXISTS tmp_dwi_scanned_tokens;
                    ROLLBACK;
                    RESIGNAL;
                END;

                START TRANSACTION;

                SELECT status, requested_at, due_date
                INTO v_loan_status, v_requested_at, v_due_date
                FROM loans
                WHERE id = p_loan_id
                FOR UPDATE;

                IF NOT v_loan_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Pengajuan tidak ditemukan.';
                END IF;

                IF v_loan_status <> 'diajukan' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Pengajuan ini tidak lagi dapat diproses.';
                END IF;

                IF NOT EXISTS (
                    SELECT 1
                    FROM users
                    WHERE id = p_staff_id
                      AND role = 'petugas'
                      AND status = 'aktif'
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Aktor bukan Petugas aktif.';
                END IF;

                IF DATE(v_requested_at) <> DATE(p_now) OR v_due_date < DATE(p_now) THEN
                    UPDATE loans
                    SET status = 'kedaluwarsa', updated_at = p_now
                    WHERE id = p_loan_id;

                    COMMIT;
                    LEAVE main;
                END IF;

                IF p_tokens IS NULL OR JSON_TYPE(p_tokens) <> 'ARRAY' OR JSON_LENGTH(p_tokens) = 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Scan QR unit wajib diisi.';
                END IF;

                DROP TEMPORARY TABLE IF EXISTS tmp_dwi_scanned_tokens;
                CREATE TEMPORARY TABLE tmp_dwi_scanned_tokens (
                    qr_token VARCHAR(64) NULL
                ) ENGINE=MEMORY;

                WHILE v_index < JSON_LENGTH(p_tokens) DO
                    INSERT INTO tmp_dwi_scanned_tokens (qr_token)
                    VALUES (JSON_UNQUOTE(JSON_EXTRACT(p_tokens, CONCAT('$[', v_index, ']'))));
                    SET v_index = v_index + 1;
                END WHILE;

                SELECT COUNT(*), COUNT(DISTINCT qr_token)
                INTO v_token_count, v_distinct_token_count
                FROM tmp_dwi_scanned_tokens;

                IF v_token_count <> v_distinct_token_count OR EXISTS (
                    SELECT 1 FROM tmp_dwi_scanned_tokens WHERE qr_token IS NULL OR qr_token = ''
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:QR unit tidak boleh kosong atau duplikat.';
                END IF;

                SELECT COUNT(*)
                INTO v_found_unit_count
                FROM asset_units
                INNER JOIN tmp_dwi_scanned_tokens ON tmp_dwi_scanned_tokens.qr_token = asset_units.qr_token;

                IF v_found_unit_count <> v_token_count THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Satu atau beberapa QR tidak terdaftar.';
                END IF;

                SET v_index = 0;

                WHILE v_index < v_token_count DO
                    SET v_loan_found = TRUE;

                    SELECT qr_token
                    INTO v_current_token
                    FROM tmp_dwi_scanned_tokens
                    ORDER BY qr_token
                    LIMIT v_index, 1;

                    SELECT asset_units.status, asset_units.`condition`, assets.active, categories.active
                    INTO v_current_unit_status, v_current_condition, v_asset_active, v_category_active
                    FROM asset_units
                    INNER JOIN assets ON assets.id = asset_units.asset_id
                    INNER JOIN categories ON categories.id = assets.category_id
                    WHERE asset_units.qr_token = v_current_token
                    FOR UPDATE;

                    IF NOT v_loan_found THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Satu atau beberapa QR tidak terdaftar.';
                    END IF;

                    IF v_current_unit_status <> 'tersedia'
                       OR v_current_condition <> 'baik'
                       OR NOT v_asset_active
                       OR NOT v_category_active THEN
                        SET v_invalid_unit_count = v_invalid_unit_count + 1;
                    END IF;

                    SET v_index = v_index + 1;
                END WHILE;

                IF v_invalid_unit_count > 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Unit tidak aktif, tidak tersedia, atau kondisinya bukan baik.';
                END IF;

                SELECT COUNT(*)
                INTO v_mismatched_asset_count
                FROM loan_items
                LEFT JOIN (
                    SELECT asset_units.asset_id, COUNT(*) AS scanned_quantity
                    FROM asset_units
                    INNER JOIN tmp_dwi_scanned_tokens ON tmp_dwi_scanned_tokens.qr_token = asset_units.qr_token
                    GROUP BY asset_units.asset_id
                ) AS scanned_assets ON scanned_assets.asset_id = loan_items.asset_id
                WHERE loan_items.loan_id = p_loan_id
                  AND COALESCE(scanned_assets.scanned_quantity, 0) <> loan_items.quantity;

                SELECT COUNT(*)
                INTO v_extra_asset_count
                FROM asset_units
                INNER JOIN tmp_dwi_scanned_tokens ON tmp_dwi_scanned_tokens.qr_token = asset_units.qr_token
                LEFT JOIN loan_items
                    ON loan_items.loan_id = p_loan_id
                   AND loan_items.asset_id = asset_units.asset_id
                WHERE loan_items.id IS NULL;

                IF v_mismatched_asset_count > 0 OR v_extra_asset_count > 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Jumlah scan tidak cocok untuk setiap jenis alat.';
                END IF;

                INSERT INTO loan_units (
                    loan_item_id,
                    asset_unit_id,
                    status,
                    handed_over_at,
                    created_at,
                    updated_at
                )
                SELECT loan_items.id, asset_units.id, 'dipinjam', p_now, p_now, p_now
                FROM tmp_dwi_scanned_tokens
                INNER JOIN asset_units ON asset_units.qr_token = tmp_dwi_scanned_tokens.qr_token
                INNER JOIN loan_items
                    ON loan_items.loan_id = p_loan_id
                   AND loan_items.asset_id = asset_units.asset_id
                ORDER BY asset_units.id;

                UPDATE asset_units
                INNER JOIN tmp_dwi_scanned_tokens ON tmp_dwi_scanned_tokens.qr_token = asset_units.qr_token
                SET asset_units.status = 'dipinjam', asset_units.updated_at = p_now;

                UPDATE loans
                SET staff_id = p_staff_id,
                    loan_date = DATE(p_now),
                    status = 'dipinjam',
                    approved_at = p_now,
                    updated_at = p_now
                WHERE id = p_loan_id;

                DROP TEMPORARY TABLE tmp_dwi_scanned_tokens;
                COMMIT;
            END
            SQL);
    }

    public function down(): void
    {
        // Keep the concurrency fix when rolling back application releases.
    }
};
