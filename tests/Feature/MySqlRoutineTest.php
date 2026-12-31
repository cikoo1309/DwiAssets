<?php

use App\Models\ActivityLog;
use App\Models\Asset;
use App\Models\AssetUnit;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\LoanUnit;
use App\Models\ReturnBatch;
use App\Models\User;
use App\Services\TransactionConfirmationService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

$databaseTestTrait = in_array(env('DB_CONNECTION'), ['mysql', 'mariadb'], true)
    ? DatabaseMigrations::class
    : LazilyRefreshDatabase::class;

uses($databaseTestTrait);

beforeEach(function (): void {
    if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
        $this->markTestSkipped('MySQL-only routines are covered by the dedicated MySQL test run.');
    }
});

test('MySQL stock and late-fee functions return expected values', function () {
    $category = Category::create(['name' => 'Routine function category']);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'Routine function asset']);

    foreach ([
        ['status' => 'tersedia', 'condition' => 'baik'],
        ['status' => 'dipinjam', 'condition' => 'baik'],
        ['status' => 'tersedia', 'condition' => 'rusak'],
    ] as $index => $attributes) {
        AssetUnit::create([
            'asset_id' => $asset->id,
            'inventory_code' => 'FN-00'.($index + 1),
            'qr_token' => (string) Str::uuid(),
            ...$attributes,
        ]);
    }

    $stock = DB::selectOne('SELECT fn_stok_tersedia(?) AS available_units', [$asset->id]);
    $lateDays = DB::selectOne("SELECT fn_hari_terlambat('2026-12-28', '2026-12-31') AS days")->days;
    $earlyDays = DB::selectOne("SELECT fn_hari_terlambat('2026-12-31', '2026-12-28') AS days")->days;
    $unknownLateDays = DB::selectOne('SELECT fn_hari_terlambat(NULL, NULL) AS days')->days;
    $fine = DB::selectOne('SELECT fn_hitung_denda(3, 25) AS amount')->amount;
    $unknownFine = DB::selectOne('SELECT fn_hitung_denda(NULL, 25) AS amount')->amount;

    expect((int) $stock->available_units)->toBe(1)
        ->and((int) $lateDays)->toBe(3)
        ->and((int) $earlyDays)->toBe(0)
        ->and($unknownLateDays)->toBeNull()
        ->and((int) $fine)->toBe(75)
        ->and($unknownFine)->toBeNull();
});

test('MySQL loan and return triggers record one audit row per insert and status change', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $loan = Loan::create([
        'borrower_id' => $borrower->id,
        'requested_at' => now(),
        'due_date' => today()->addDay(),
        'status' => 'diajukan',
    ]);

    $loan->update([
        'staff_id' => $staff->id,
        'loan_date' => today(),
        'approved_at' => now(),
        'status' => 'dipinjam',
    ]);
    $loan->update(['updated_at' => now()]);

    $returnBatch = ReturnBatch::create([
        'loan_id' => $loan->id,
        'borrower_id' => $borrower->id,
        'requested_at' => now(),
        'status' => 'menunggu_verifikasi',
    ]);
    $returnBatch->update([
        'staff_id' => $staff->id,
        'verified_at' => now(),
        'status' => 'diverifikasi',
    ]);
    $returnBatch->update(['updated_at' => now()]);

    expect(ActivityLog::query()->where('entity_type', 'Loan')->where('entity_id', $loan->id)->count())->toBe(2)
        ->and(ActivityLog::query()->where('entity_type', 'ReturnBatch')->where('entity_id', $returnBatch->id)->count())->toBe(2)
        ->and(ActivityLog::query()->where('action', 'loan.requested')->where('entity_id', $loan->id)->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'loan.handed_over')->where('entity_id', $loan->id)->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'return.requested')->where('entity_id', $returnBatch->id)->exists())->toBeTrue()
        ->and(ActivityLog::query()->where('action', 'return.verified')->where('entity_id', $returnBatch->id)->exists())->toBeTrue();
});

test('Admin unit correction procedure commits valid changes and rolls back rejected changes', function () {
    $admin = User::factory()->admin()->create();
    $category = Category::create(['name' => 'Routine correction category']);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'Routine correction asset']);
    $unit = AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'COR-001',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'tersedia',
    ]);

    $this->actingAs($admin)
        ->patch(route('admin.units.update', $unit), [
            'condition' => 'rusak',
            'status' => 'nonaktif',
            'notes' => 'Layar retak',
        ])
        ->assertRedirect(route('admin.inventory.index'));

    $this->actingAs($admin)
        ->patch(route('admin.units.update', $unit->fresh()), [
            'condition' => 'rusak',
            'status' => 'tersedia',
            'notes' => 'Invalid available damaged unit',
        ])
        ->assertSessionHasErrors('status');

    expect($unit->fresh()->condition)->toBe('rusak')
        ->and($unit->fresh()->status)->toBe('nonaktif')
        ->and(ActivityLog::query()->where('action', 'unit.updated')->where('entity_id', $unit->id)->count())->toBe(1);
});

test('concurrent MySQL handoffs cannot lend one physical unit twice', function () {
    if (! function_exists('proc_open')) {
        $this->markTestSkipped('The PHP proc_open function is required for independent MySQL connections.');
    }

    $staff = User::factory()->petugas()->create();
    $borrowers = [User::factory()->create(), User::factory()->create()];
    $category = Category::create(['name' => 'Concurrent approval category']);
    $asset = Asset::create(['category_id' => $category->id, 'name' => 'Concurrent approval asset']);
    $unit = AssetUnit::create([
        'asset_id' => $asset->id,
        'inventory_code' => 'RACE-001',
        'qr_token' => (string) Str::uuid(),
        'condition' => 'baik',
        'status' => 'tersedia',
    ]);
    $loans = [];

    foreach ($borrowers as $borrower) {
        $loan = Loan::create([
            'borrower_id' => $borrower->id,
            'requested_at' => now(),
            'due_date' => today()->addDay(),
            'status' => 'diajukan',
        ]);
        LoanItem::create([
            'loan_id' => $loan->id,
            'asset_id' => $asset->id,
            'quantity' => 1,
        ]);
        $loans[] = $loan;
    }

    $raceDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dwiassets-race-'.Str::uuid();
    mkdir($raceDirectory);
    $gatePath = $raceDirectory.DIRECTORY_SEPARATOR.'start';
    $workerPath = base_path('tests/Support/mysql_approve_process.php');
    $processes = [];
    $results = [];
    $lockConnection = DB::connection()->getPdo();

    try {
        $lockConnection->beginTransaction();
        $lockConnection->prepare('SELECT id FROM asset_units WHERE id = ? FOR UPDATE')->execute([$unit->id]);
        $lockProbe = new PDO(
            'mysql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE').';charset=utf8mb4',
            getenv('DB_USERNAME'),
            getenv('DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        try {
            $lockProbe->prepare('SELECT id FROM asset_units WHERE id = ? FOR UPDATE NOWAIT')->execute([$unit->id]);
            throw new RuntimeException('The test lock did not block an independent connection.');
        } catch (PDOException $exception) {
            expect((int) ($exception->errorInfo[1] ?? 0))->toBe(3572);
        }

        foreach ($loans as $index => $loan) {
            $readyPath = $raceDirectory.DIRECTORY_SEPARATOR.'ready-'.$index;
            $environment = array_merge(getenv(), [
                'DWIA_RACE_GATE_PATH' => $gatePath,
                'DWIA_RACE_READY_PATH' => $readyPath,
                'DWIA_RACE_LOAN_ID' => (string) $loan->id,
                'DWIA_RACE_STAFF_ID' => (string) $staff->id,
                'DWIA_RACE_QR_TOKEN' => $unit->qr_token,
                'DWIA_RACE_NOW' => now()->format('Y-m-d H:i:s'),
            ]);
            $pipes = [];
            $process = proc_open(
                [PHP_BINARY, $workerPath],
                [
                    0 => ['pipe', 'r'],
                    1 => ['pipe', 'w'],
                    2 => ['pipe', 'w'],
                ],
                $pipes,
                base_path(),
                $environment,
                ['bypass_shell' => true],
            );

            if (! is_resource($process)) {
                throw new RuntimeException('Could not start a MySQL race worker.');
            }

            fclose($pipes[0]);
            $processes[] = ['process' => $process, 'pipes' => $pipes, 'ready_path' => $readyPath];
        }

        $readyDeadline = microtime(true) + 10;

        while (count(array_filter($processes, fn (array $worker) => file_exists($worker['ready_path']))) < 2
            && microtime(true) < $readyDeadline) {
            usleep(10_000);
        }

        expect(count(array_filter($processes, fn (array $worker) => file_exists($worker['ready_path']))))->toBe(2);

        file_put_contents($gatePath, 'start', LOCK_EX);
        usleep(300_000);
        $lockConnection->commit();

        foreach ($processes as &$worker) {
            $output = stream_get_contents($worker['pipes'][1]);
            $errorOutput = stream_get_contents($worker['pipes'][2]);
            fclose($worker['pipes'][1]);
            fclose($worker['pipes'][2]);
            $exitCode = proc_close($worker['process']);
            $worker['process'] = null;
            $worker['pipes'] = [];

            expect($exitCode)->toBe(0, $errorOutput);
            $results[] = json_decode(trim($output), true, flags: JSON_THROW_ON_ERROR);
        }
        unset($worker);
    } finally {
        if ($lockConnection->inTransaction()) {
            $lockConnection->rollBack();
        }

        if (! file_exists($gatePath)) {
            file_put_contents($gatePath, 'start', LOCK_EX);
        }

        foreach ($processes as $worker) {
            if (is_resource($worker['process'])) {
                proc_terminate($worker['process']);
                proc_close($worker['process']);
            }

            foreach ($worker['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    fclose($pipe);
                }
            }
        }

        foreach (array_merge([$gatePath], array_column($processes, 'ready_path')) as $temporaryPath) {
            if (file_exists($temporaryPath)) {
                unlink($temporaryPath);
            }
        }

        rmdir($raceDirectory);
    }

    $successes = array_filter($results, fn (array $result) => $result['success']);
    $rejections = array_values(array_filter($results, fn (array $result) => ! $result['success']));
    $loanIds = array_map(fn (Loan $loan) => $loan->id, $loans);

    expect(count($successes))->toBe(1, json_encode($results, JSON_THROW_ON_ERROR))
        ->and(count($rejections))->toBe(1)
        ->and($rejections[0]['mysql_code'])->toBe(1644)
        ->and(Loan::query()->whereIn('id', $loanIds)->where('status', 'dipinjam')->count())->toBe(1)
        ->and(Loan::query()->whereIn('id', $loanIds)->where('status', 'diajukan')->count())->toBe(1)
        ->and(LoanUnit::query()->whereHas('loanItem', fn ($query) => $query->whereIn('loan_id', $loanIds))->where('asset_unit_id', $unit->id)->count())->toBe(1)
        ->and(ActivityLog::query()->where('action', 'loan.handed_over')->whereIn('entity_id', $loanIds)->count())->toBe(1);
});

test('MySQL loan rejection procedure records the decision and rejects a second attempt', function () {
    $borrower = User::factory()->create();
    $staff = User::factory()->petugas()->create();
    $loan = Loan::create([
        'borrower_id' => $borrower->id,
        'requested_at' => now(),
        'due_date' => today()->addDay(),
        'status' => 'diajukan',
    ]);
    $confirmation = app(TransactionConfirmationService::class)->ensureForLoan($loan);

    $this->actingAs($staff)
        ->post(route('staff.confirmations.store'), [
            'type' => 'loan',
            'qr_token' => $confirmation->qr_token,
        ])
        ->assertRedirect(route('staff.loans.show', $loan));

    $this->post(route('staff.loans.reject', $loan), ['reason' => 'Jadwal laboratorium penuh'])
        ->assertRedirect(route('staff.loans.show', $loan));

    $this->post(route('staff.loans.reject', $loan), ['reason' => 'Percobaan kedua'])
        ->assertForbidden();

    expect($loan->fresh()->status)->toBe('ditolak')
        ->and($loan->fresh()->rejection_reason)->toBe('Jadwal laboratorium penuh')
        ->and(ActivityLog::query()->where('action', 'loan.rejected')->where('entity_id', $loan->id)->count())->toBe(1);
});
