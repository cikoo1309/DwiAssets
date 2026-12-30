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

        foreach ([
            'DROP TRIGGER IF EXISTS trg_loans_ai',
            'DROP TRIGGER IF EXISTS trg_loans_au',
            'DROP TRIGGER IF EXISTS trg_returns_ai',
            'DROP TRIGGER IF EXISTS trg_returns_au',
            'DROP PROCEDURE IF EXISTS sp_setujui_peminjaman',
            'DROP PROCEDURE IF EXISTS sp_tolak_peminjaman',
            'DROP PROCEDURE IF EXISTS sp_ajukan_pengembalian',
            'DROP PROCEDURE IF EXISTS sp_proses_pengembalian',
            'DROP PROCEDURE IF EXISTS sp_tolak_pengembalian',
            'DROP PROCEDURE IF EXISTS sp_koreksi_unit',
            'DROP FUNCTION IF EXISTS fn_stok_tersedia',
            'DROP FUNCTION IF EXISTS fn_hari_terlambat',
            'DROP FUNCTION IF EXISTS fn_hitung_denda',
        ] as $statement) {
            DB::unprepared($statement);
        }

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION fn_stok_tersedia(p_asset_id BIGINT UNSIGNED)
            RETURNS BIGINT UNSIGNED
            READS SQL DATA
            BEGIN
                DECLARE v_available BIGINT UNSIGNED DEFAULT 0;

                SELECT COUNT(*)
                INTO v_available
                FROM asset_units
                WHERE asset_id = p_asset_id
                  AND status = 'tersedia'
                  AND `condition` = 'baik';

                RETURN v_available;
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION fn_hari_terlambat(p_due_date DATE, p_actual_date DATE)
            RETURNS INT UNSIGNED
            DETERMINISTIC
            NO SQL
            BEGIN
                IF p_due_date IS NULL OR p_actual_date IS NULL THEN
                    RETURN NULL;
                END IF;

                RETURN GREATEST(0, DATEDIFF(p_actual_date, p_due_date));
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION fn_hitung_denda(p_late_days INT UNSIGNED, p_daily_rate INT UNSIGNED)
            RETURNS DECIMAL(20, 0)
            DETERMINISTIC
            NO SQL
            BEGIN
                IF p_daily_rate IS NULL OR p_late_days IS NULL THEN
                    RETURN NULL;
                END IF;

                RETURN p_late_days * p_daily_rate;
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_loans_ai
            AFTER INSERT ON loans
            FOR EACH ROW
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
                NEW.borrower_id,
                'loan.requested',
                'Loan',
                NEW.id,
                'Pengajuan peminjaman dibuat.',
                NEW.created_at,
                NEW.created_at,
                NEW.created_at
            )
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_loans_au
            AFTER UPDATE ON loans
            FOR EACH ROW
            BEGIN
                IF NOT (OLD.status <=> NEW.status) THEN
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
                        CASE
                            WHEN NEW.status = 'dibatalkan' THEN NEW.borrower_id
                            ELSE NEW.staff_id
                        END,
                        CASE NEW.status
                            WHEN 'dipinjam' THEN 'loan.handed_over'
                            WHEN 'ditolak' THEN 'loan.rejected'
                            WHEN 'dibatalkan' THEN 'loan.cancelled'
                            WHEN 'kedaluwarsa' THEN 'loan.expired'
                            ELSE 'loan.status_changed'
                        END,
                        'Loan',
                        NEW.id,
                        CONCAT('Status peminjaman berubah menjadi ', NEW.status, '.'),
                        NEW.updated_at,
                        NEW.updated_at,
                        NEW.updated_at
                    );
                END IF;
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_returns_ai
            AFTER INSERT ON `returns`
            FOR EACH ROW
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
                NEW.borrower_id,
                'return.requested',
                'ReturnBatch',
                NEW.id,
                'Peminjam mengajukan pengembalian unit.',
                NEW.created_at,
                NEW.created_at,
                NEW.created_at
            )
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_returns_au
            AFTER UPDATE ON `returns`
            FOR EACH ROW
            BEGIN
                IF NOT (OLD.status <=> NEW.status) THEN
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
                        NEW.staff_id,
                        CASE NEW.status
                            WHEN 'diverifikasi' THEN 'return.verified'
                            WHEN 'ditolak' THEN 'return.rejected'
                            ELSE 'return.status_changed'
                        END,
                        'ReturnBatch',
                        NEW.id,
                        CONCAT('Status batch pengembalian berubah menjadi ', NEW.status, '.'),
                        NEW.updated_at,
                        NEW.updated_at,
                        NEW.updated_at
                    );
                END IF;
            END
            SQL);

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

        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE sp_tolak_peminjaman(
                IN p_loan_id BIGINT UNSIGNED,
                IN p_staff_id BIGINT UNSIGNED,
                IN p_reason TEXT,
                IN p_now DATETIME
            )
            main: BEGIN
                DECLARE v_loan_status VARCHAR(32);
                DECLARE v_requested_at DATETIME;
                DECLARE v_loan_found BOOLEAN DEFAULT TRUE;

                DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_loan_found = FALSE;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    ROLLBACK;
                    RESIGNAL;
                END;

                START TRANSACTION;

                SELECT status, requested_at
                INTO v_loan_status, v_requested_at
                FROM loans
                WHERE id = p_loan_id
                FOR UPDATE;

                IF NOT v_loan_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Pengajuan tidak ditemukan.';
                END IF;

                IF v_loan_status <> 'diajukan' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Pengajuan ini tidak lagi dapat diproses.';
                END IF;

                IF p_reason IS NULL OR CHAR_LENGTH(TRIM(p_reason)) = 0 OR CHAR_LENGTH(p_reason) > 2000 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Alasan penolakan wajib diisi.';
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

                IF DATE(v_requested_at) <> DATE(p_now) THEN
                    UPDATE loans
                    SET status = 'kedaluwarsa', updated_at = p_now
                    WHERE id = p_loan_id;
                ELSE
                    UPDATE loans
                    SET staff_id = p_staff_id,
                        status = 'ditolak',
                        rejection_reason = p_reason,
                        updated_at = p_now
                    WHERE id = p_loan_id;
                END IF;

                COMMIT;
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE sp_ajukan_pengembalian(
                IN p_loan_id BIGINT UNSIGNED,
                IN p_borrower_id BIGINT UNSIGNED,
                IN p_tokens JSON,
                IN p_now DATETIME,
                OUT p_return_id BIGINT UNSIGNED
            )
            BEGIN
                DECLARE v_borrower_id BIGINT UNSIGNED;
                DECLARE v_loan_status VARCHAR(32);
                DECLARE v_loan_found BOOLEAN DEFAULT TRUE;
                DECLARE v_token_count INT UNSIGNED DEFAULT 0;
                DECLARE v_distinct_token_count INT UNSIGNED DEFAULT 0;
                DECLARE v_found_unit_count INT UNSIGNED DEFAULT 0;
                DECLARE v_eligible_unit_count INT UNSIGNED DEFAULT 0;
                DECLARE v_index INT UNSIGNED DEFAULT 0;

                DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_loan_found = FALSE;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    DROP TEMPORARY TABLE IF EXISTS tmp_dwi_scanned_tokens;
                    ROLLBACK;
                    RESIGNAL;
                END;

                START TRANSACTION;

                SELECT borrower_id, status
                INTO v_borrower_id, v_loan_status
                FROM loans
                WHERE id = p_loan_id
                FOR UPDATE;

                IF NOT v_loan_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Peminjaman tidak ditemukan.';
                END IF;

                IF v_borrower_id <> p_borrower_id THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Transaksi bukan milik peminjam ini.';
                END IF;

                IF v_loan_status NOT IN ('dipinjam', 'sebagian_dikembalikan') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Transaksi ini tidak memiliki unit yang dapat dikembalikan.';
                END IF;

                IF NOT EXISTS (
                    SELECT 1
                    FROM users
                    WHERE id = p_borrower_id
                      AND role = 'peminjam'
                      AND status = 'aktif'
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Aktor bukan Peminjam aktif.';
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

                UPDATE asset_units
                SET updated_at = updated_at
                WHERE qr_token IN (SELECT qr_token FROM tmp_dwi_scanned_tokens);

                SELECT COUNT(*)
                INTO v_found_unit_count
                FROM asset_units
                INNER JOIN tmp_dwi_scanned_tokens ON tmp_dwi_scanned_tokens.qr_token = asset_units.qr_token;

                SELECT COUNT(*)
                INTO v_eligible_unit_count
                FROM loan_units
                INNER JOIN loan_items ON loan_items.id = loan_units.loan_item_id
                INNER JOIN asset_units ON asset_units.id = loan_units.asset_unit_id
                INNER JOIN tmp_dwi_scanned_tokens ON tmp_dwi_scanned_tokens.qr_token = asset_units.qr_token
                WHERE loan_items.loan_id = p_loan_id
                  AND loan_units.status = 'dipinjam'
                  AND asset_units.status = 'dipinjam';

                IF v_found_unit_count <> v_token_count OR v_eligible_unit_count <> v_token_count THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:QR tidak terdaftar, bukan bagian transaksi, atau unit sedang tidak dapat dikembalikan.';
                END IF;

                INSERT INTO `returns` (
                    loan_id,
                    borrower_id,
                    status,
                    requested_at,
                    created_at,
                    updated_at
                ) VALUES (
                    p_loan_id,
                    p_borrower_id,
                    'menunggu_verifikasi',
                    p_now,
                    p_now,
                    p_now
                );

                SET p_return_id = LAST_INSERT_ID();

                INSERT INTO return_items (
                    return_id,
                    loan_unit_id,
                    borrower_scanned_at,
                    created_at,
                    updated_at
                )
                SELECT p_return_id, loan_units.id, p_now, p_now, p_now
                FROM loan_units
                INNER JOIN loan_items ON loan_items.id = loan_units.loan_item_id
                INNER JOIN asset_units ON asset_units.id = loan_units.asset_unit_id
                INNER JOIN tmp_dwi_scanned_tokens ON tmp_dwi_scanned_tokens.qr_token = asset_units.qr_token
                WHERE loan_items.loan_id = p_loan_id
                  AND loan_units.status = 'dipinjam'
                ORDER BY asset_units.id;

                UPDATE loan_units
                INNER JOIN return_items ON return_items.loan_unit_id = loan_units.id
                SET loan_units.status = 'menunggu_verifikasi',
                    loan_units.updated_at = p_now
                WHERE return_items.return_id = p_return_id;

                DROP TEMPORARY TABLE tmp_dwi_scanned_tokens;
                COMMIT;
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE sp_proses_pengembalian(
                IN p_return_id BIGINT UNSIGNED,
                IN p_staff_id BIGINT UNSIGNED,
                IN p_tokens JSON,
                IN p_conditions JSON,
                IN p_now DATETIME
            )
            BEGIN
                DECLARE v_loan_id BIGINT UNSIGNED;
                DECLARE v_loan_found BOOLEAN DEFAULT TRUE;
                DECLARE v_batch_status VARCHAR(32);
                DECLARE v_due_date DATE;
                DECLARE v_item_count INT UNSIGNED DEFAULT 0;
                DECLARE v_token_count INT UNSIGNED DEFAULT 0;
                DECLARE v_distinct_token_count INT UNSIGNED DEFAULT 0;
                DECLARE v_matched_token_count INT UNSIGNED DEFAULT 0;
                DECLARE v_condition_count INT UNSIGNED DEFAULT 0;
                DECLARE v_distinct_condition_count INT UNSIGNED DEFAULT 0;
                DECLARE v_matched_condition_count INT UNSIGNED DEFAULT 0;
                DECLARE v_invalid_unit_count INT UNSIGNED DEFAULT 0;
                DECLARE v_index INT UNSIGNED DEFAULT 0;
                DECLARE v_condition_keys JSON;
                DECLARE v_condition_key VARCHAR(32);

                DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_loan_found = FALSE;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    DROP TEMPORARY TABLE IF EXISTS tmp_dwi_scanned_tokens;
                    DROP TEMPORARY TABLE IF EXISTS tmp_dwi_return_conditions;
                    ROLLBACK;
                    RESIGNAL;
                END;

                SELECT loan_id
                INTO v_loan_id
                FROM `returns`
                WHERE id = p_return_id;

                IF NOT v_loan_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Batch pengembalian tidak ditemukan.';
                END IF;

                SET v_loan_found = TRUE;
                START TRANSACTION;

                SELECT due_date
                INTO v_due_date
                FROM loans
                WHERE id = v_loan_id
                FOR UPDATE;

                IF NOT v_loan_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Peminjaman tidak ditemukan.';
                END IF;

                SELECT status
                INTO v_batch_status
                FROM `returns`
                WHERE id = p_return_id
                FOR UPDATE;

                IF v_batch_status <> 'menunggu_verifikasi' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Batch pengembalian ini tidak lagi menunggu verifikasi.';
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

                IF p_tokens IS NULL OR JSON_TYPE(p_tokens) <> 'ARRAY' OR JSON_LENGTH(p_tokens) = 0
                   OR p_conditions IS NULL OR JSON_TYPE(p_conditions) <> 'OBJECT' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Scan QR dan kondisi unit wajib diisi.';
                END IF;

                DROP TEMPORARY TABLE IF EXISTS tmp_dwi_scanned_tokens;
                DROP TEMPORARY TABLE IF EXISTS tmp_dwi_return_conditions;
                CREATE TEMPORARY TABLE tmp_dwi_scanned_tokens (
                    qr_token VARCHAR(64) NULL
                ) ENGINE=MEMORY;
                CREATE TEMPORARY TABLE tmp_dwi_return_conditions (
                    return_item_id BIGINT UNSIGNED NULL,
                    returned_condition VARCHAR(10) NULL
                ) ENGINE=MEMORY;

                WHILE v_index < JSON_LENGTH(p_tokens) DO
                    INSERT INTO tmp_dwi_scanned_tokens (qr_token)
                    VALUES (JSON_UNQUOTE(JSON_EXTRACT(p_tokens, CONCAT('$[', v_index, ']'))));
                    SET v_index = v_index + 1;
                END WHILE;

                SET v_index = 0;
                SET v_condition_keys = JSON_KEYS(p_conditions);

                WHILE v_index < JSON_LENGTH(v_condition_keys) DO
                    SET v_condition_key = JSON_UNQUOTE(JSON_EXTRACT(v_condition_keys, CONCAT('$[', v_index, ']')));
                    INSERT INTO tmp_dwi_return_conditions (return_item_id, returned_condition)
                    VALUES (
                        CAST(v_condition_key AS UNSIGNED),
                        JSON_UNQUOTE(JSON_EXTRACT(p_conditions, CONCAT('$."', v_condition_key, '"')))
                    );
                    SET v_index = v_index + 1;
                END WHILE;

                SELECT COUNT(*), COUNT(DISTINCT qr_token)
                INTO v_token_count, v_distinct_token_count
                FROM tmp_dwi_scanned_tokens;
                SELECT COUNT(*), COUNT(DISTINCT return_item_id)
                INTO v_condition_count, v_distinct_condition_count
                FROM tmp_dwi_return_conditions;
                SELECT COUNT(*)
                INTO v_item_count
                FROM return_items
                WHERE return_id = p_return_id;

                IF v_token_count <> v_distinct_token_count OR v_condition_count <> v_distinct_condition_count
                   OR v_item_count = 0 OR v_token_count <> v_item_count OR v_condition_count <> v_item_count THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Scan Petugas harus cocok tepat dengan seluruh unit dalam batch.';
                END IF;

                UPDATE asset_units
                SET updated_at = updated_at
                WHERE qr_token IN (SELECT qr_token FROM tmp_dwi_scanned_tokens);

                SELECT COUNT(*)
                INTO v_matched_token_count
                FROM return_items
                INNER JOIN loan_units ON loan_units.id = return_items.loan_unit_id
                INNER JOIN asset_units ON asset_units.id = loan_units.asset_unit_id
                INNER JOIN tmp_dwi_scanned_tokens ON tmp_dwi_scanned_tokens.qr_token = asset_units.qr_token
                WHERE return_items.return_id = p_return_id;

                SELECT COUNT(*)
                INTO v_matched_condition_count
                FROM return_items
                INNER JOIN tmp_dwi_return_conditions ON tmp_dwi_return_conditions.return_item_id = return_items.id
                WHERE return_items.return_id = p_return_id
                  AND tmp_dwi_return_conditions.returned_condition IN ('baik', 'rusak');

                SELECT COUNT(*)
                INTO v_invalid_unit_count
                FROM return_items
                INNER JOIN loan_units ON loan_units.id = return_items.loan_unit_id
                INNER JOIN asset_units ON asset_units.id = loan_units.asset_unit_id
                WHERE return_items.return_id = p_return_id
                  AND (loan_units.status <> 'menunggu_verifikasi' OR asset_units.status <> 'dipinjam');

                IF v_matched_token_count <> v_item_count OR v_matched_condition_count <> v_item_count
                   OR v_invalid_unit_count > 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Scan atau kondisi unit tidak cocok dengan batch.';
                END IF;

                UPDATE return_items
                INNER JOIN loan_units ON loan_units.id = return_items.loan_unit_id
                INNER JOIN loan_items ON loan_items.id = loan_units.loan_item_id
                INNER JOIN assets ON assets.id = loan_items.asset_id
                INNER JOIN categories ON categories.id = assets.category_id
                INNER JOIN tmp_dwi_return_conditions ON tmp_dwi_return_conditions.return_item_id = return_items.id
                SET return_items.staff_scanned_at = p_now,
                    return_items.returned_condition = tmp_dwi_return_conditions.returned_condition,
                    return_items.actual_return_date = DATE(p_now),
                    return_items.late_days = fn_hari_terlambat(v_due_date, DATE(p_now)),
                    return_items.fine_rate_snapshot = categories.daily_fine_rate,
                    return_items.fine_amount = fn_hitung_denda(
                        fn_hari_terlambat(v_due_date, DATE(p_now)),
                        categories.daily_fine_rate
                    ),
                    return_items.updated_at = p_now
                WHERE return_items.return_id = p_return_id;

                UPDATE asset_units
                INNER JOIN loan_units ON loan_units.asset_unit_id = asset_units.id
                INNER JOIN return_items ON return_items.loan_unit_id = loan_units.id
                SET asset_units.`condition` = return_items.returned_condition,
                    asset_units.status = IF(return_items.returned_condition = 'baik', 'tersedia', 'nonaktif'),
                    asset_units.updated_at = p_now
                WHERE return_items.return_id = p_return_id;

                UPDATE loan_units
                INNER JOIN return_items ON return_items.loan_unit_id = loan_units.id
                SET loan_units.status = 'dikembalikan',
                    loan_units.updated_at = p_now
                WHERE return_items.return_id = p_return_id;

                UPDATE `returns`
                SET status = 'diverifikasi',
                    staff_id = p_staff_id,
                    verified_at = p_now,
                    updated_at = p_now
                WHERE id = p_return_id;

                UPDATE loans
                SET status = (
                    SELECT CASE
                        WHEN SUM(loan_units.status = 'hilang') > 0 THEN 'perlu_penyelesaian'
                        WHEN SUM(loan_units.status = 'dikembalikan') = COUNT(*) THEN 'dikembalikan'
                        WHEN SUM(loan_units.status = 'dikembalikan') > 0 THEN 'sebagian_dikembalikan'
                        ELSE 'dipinjam'
                    END
                    FROM loan_items
                    INNER JOIN loan_units ON loan_units.loan_item_id = loan_items.id
                    WHERE loan_items.loan_id = v_loan_id
                ),
                updated_at = p_now
                WHERE id = v_loan_id;

                DROP TEMPORARY TABLE tmp_dwi_scanned_tokens;
                DROP TEMPORARY TABLE tmp_dwi_return_conditions;
                COMMIT;
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE sp_tolak_pengembalian(
                IN p_return_id BIGINT UNSIGNED,
                IN p_staff_id BIGINT UNSIGNED,
                IN p_reason TEXT,
                IN p_now DATETIME
            )
            BEGIN
                DECLARE v_loan_id BIGINT UNSIGNED;
                DECLARE v_loan_found BOOLEAN DEFAULT TRUE;
                DECLARE v_batch_status VARCHAR(32);
                DECLARE v_item_count INT UNSIGNED DEFAULT 0;
                DECLARE v_pending_count INT UNSIGNED DEFAULT 0;

                DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_loan_found = FALSE;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    ROLLBACK;
                    RESIGNAL;
                END;

                SELECT loan_id
                INTO v_loan_id
                FROM `returns`
                WHERE id = p_return_id;

                IF NOT v_loan_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Batch pengembalian tidak ditemukan.';
                END IF;

                SET v_loan_found = TRUE;
                START TRANSACTION;

                SELECT id
                INTO v_loan_id
                FROM loans
                WHERE id = v_loan_id
                FOR UPDATE;

                IF NOT v_loan_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Peminjaman tidak ditemukan.';
                END IF;

                SELECT status
                INTO v_batch_status
                FROM `returns`
                WHERE id = p_return_id
                FOR UPDATE;

                IF v_batch_status <> 'menunggu_verifikasi' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Batch pengembalian ini tidak lagi menunggu verifikasi.';
                END IF;

                IF p_reason IS NULL OR CHAR_LENGTH(TRIM(p_reason)) = 0 OR CHAR_LENGTH(p_reason) > 2000 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Alasan penolakan wajib diisi.';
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

                SELECT COUNT(*)
                INTO v_item_count
                FROM return_items
                WHERE return_id = p_return_id;
                SELECT COUNT(*)
                INTO v_pending_count
                FROM return_items
                INNER JOIN loan_units ON loan_units.id = return_items.loan_unit_id
                WHERE return_items.return_id = p_return_id
                  AND loan_units.status = 'menunggu_verifikasi';

                IF v_item_count = 0 OR v_pending_count <> v_item_count THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Status unit berubah; batch tidak dapat ditolak secara aman.';
                END IF;

                UPDATE loan_units
                INNER JOIN return_items ON return_items.loan_unit_id = loan_units.id
                SET loan_units.status = 'dipinjam',
                    loan_units.updated_at = p_now
                WHERE return_items.return_id = p_return_id;

                UPDATE `returns`
                SET status = 'ditolak',
                    staff_id = p_staff_id,
                    verified_at = p_now,
                    rejection_reason = p_reason,
                    updated_at = p_now
                WHERE id = p_return_id;

                COMMIT;
            END
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE PROCEDURE sp_koreksi_unit(
                IN p_unit_id BIGINT UNSIGNED,
                IN p_admin_id BIGINT UNSIGNED,
                IN p_condition VARCHAR(10),
                IN p_status VARCHAR(10),
                IN p_notes TEXT,
                IN p_now DATETIME
            )
            BEGIN
                DECLARE v_unit_found BOOLEAN DEFAULT TRUE;
                DECLARE v_unit_status VARCHAR(16);
                DECLARE v_active_loan_count INT UNSIGNED DEFAULT 0;

                DECLARE CONTINUE HANDLER FOR NOT FOUND SET v_unit_found = FALSE;
                DECLARE EXIT HANDLER FOR SQLEXCEPTION
                BEGIN
                    ROLLBACK;
                    RESIGNAL;
                END;

                START TRANSACTION;

                SELECT status
                INTO v_unit_status
                FROM asset_units
                WHERE id = p_unit_id
                FOR UPDATE;

                IF NOT v_unit_found THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Unit inventaris tidak ditemukan.';
                END IF;

                IF NOT EXISTS (
                    SELECT 1
                    FROM users
                    WHERE id = p_admin_id
                      AND role = 'admin'
                      AND status = 'aktif'
                ) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Aktor bukan Admin aktif.';
                END IF;

                IF p_condition NOT IN ('baik', 'rusak', 'hilang')
                   OR p_status NOT IN ('tersedia', 'nonaktif') THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Kondisi atau status unit tidak valid.';
                END IF;

                IF p_condition <> 'baik' AND p_status <> 'nonaktif' THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Unit rusak atau hilang harus berstatus nonaktif.';
                END IF;

                IF p_condition = 'hilang' AND (p_notes IS NULL OR CHAR_LENGTH(TRIM(p_notes)) = 0) THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Alasan wajib diisi untuk unit yang dinyatakan hilang.';
                END IF;

                SELECT COUNT(*)
                INTO v_active_loan_count
                FROM loan_units
                WHERE asset_unit_id = p_unit_id
                  AND status IN ('dipinjam', 'menunggu_verifikasi');

                IF v_unit_status = 'dipinjam' OR v_active_loan_count > 0 THEN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'DWI:Unit yang masih terkait peminjaman aktif tidak dapat dikoreksi.';
                END IF;

                UPDATE asset_units
                SET `condition` = p_condition,
                    status = p_status,
                    notes = p_notes,
                    updated_at = p_now
                WHERE id = p_unit_id;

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
                    p_admin_id,
                    'unit.updated',
                    'AssetUnit',
                    p_unit_id,
                    'Kondisi atau status unit diperbarui.',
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

        foreach ([
            'DROP TRIGGER IF EXISTS trg_loans_ai',
            'DROP TRIGGER IF EXISTS trg_loans_au',
            'DROP TRIGGER IF EXISTS trg_returns_ai',
            'DROP TRIGGER IF EXISTS trg_returns_au',
            'DROP PROCEDURE IF EXISTS sp_setujui_peminjaman',
            'DROP PROCEDURE IF EXISTS sp_tolak_peminjaman',
            'DROP PROCEDURE IF EXISTS sp_ajukan_pengembalian',
            'DROP PROCEDURE IF EXISTS sp_proses_pengembalian',
            'DROP PROCEDURE IF EXISTS sp_tolak_pengembalian',
            'DROP PROCEDURE IF EXISTS sp_koreksi_unit',
            'DROP FUNCTION IF EXISTS fn_stok_tersedia',
            'DROP FUNCTION IF EXISTS fn_hari_terlambat',
            'DROP FUNCTION IF EXISTS fn_hitung_denda',
        ] as $statement) {
            DB::unprepared($statement);
        }
    }
};
