<?php

use App\Models\Asset;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanItem;
use App\Models\User;
use App\Services\TransactionConfirmationService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

$basePath = dirname(__DIR__, 2);
require $basePath.'/vendor/autoload.php';

$app = require $basePath.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'dwiassets_test') {
    fwrite(STDERR, "Refusing to seed a database other than the dedicated dwiassets_test MySQL schema.\n");
    exit(2);
}

$outputPath = getenv('DWIA_BENCH_DATA_PATH');

if (! is_string($outputPath) || $outputPath === '') {
    fwrite(STDERR, "DWIA_BENCH_DATA_PATH must point outside the repository to a temporary file.\n");
    exit(2);
}

if (DB::table('users')->exists() || DB::table('categories')->exists() || DB::table('asset_units')->exists()) {
    fwrite(STDERR, "The dedicated test schema must be clean; run migrate:fresh against dwiassets_test first.\n");
    exit(2);
}

$category = Category::create(['name' => 'Performance verification']);
$assets = [];

for ($assetIndex = 0; $assetIndex < 10; $assetIndex++) {
    $assets[] = Asset::create([
        'category_id' => $category->id,
        'name' => sprintf('Performance type %02d', $assetIndex + 1),
    ]);
}

$unitsByAsset = array_fill(0, count($assets), []);
$unitRows = [];
$timestamp = now()->format('Y-m-d H:i:s');

for ($unitIndex = 0; $unitIndex < 1000; $unitIndex++) {
    $assetIndex = $unitIndex % count($assets);
    $token = (string) Str::uuid();
    $unitRows[] = [
        'asset_id' => $assets[$assetIndex]->id,
        'inventory_code' => sprintf('PERF-%04d', $unitIndex + 1),
        'qr_token' => $token,
        'condition' => 'baik',
        'status' => 'tersedia',
        'created_at' => $timestamp,
        'updated_at' => $timestamp,
    ];
    $unitsByAsset[$assetIndex][] = $token;

    if (count($unitRows) === 500) {
        DB::table('asset_units')->insert($unitRows);
        $unitRows = [];
    }
}

if ($unitRows !== []) {
    DB::table('asset_units')->insert($unitRows);
}

$staffUsers = [];
$password = Hash::make('DwiAssetsBench_2026');

for ($staffIndex = 0; $staffIndex < 10; $staffIndex++) {
    $staffUsers[] = User::factory()->petugas()->create([
        'name' => sprintf('Performance staff %02d', $staffIndex + 1),
        'username' => sprintf('perf-staff-%02d', $staffIndex + 1),
        'password' => $password,
    ]);
}

$borrower = User::factory()->create([
    'name' => 'Performance borrower',
    'username' => 'perf-borrower',
    'password' => $password,
]);

$benchmarkUsers = [];

foreach ($staffUsers as $staffIndex => $staff) {
    $benchmarkUsers[$staffIndex] = [
        'username' => $staff->username,
        'loans' => [],
    ];
}

for ($round = 0; $round < 10; $round++) {
    foreach ($staffUsers as $staffIndex => $staff) {
        $asset = $assets[$staffIndex];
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
        $confirmation = app(TransactionConfirmationService::class)->ensureForLoan($loan);
        $benchmarkUsers[$staffIndex]['loans'][] = [
            'id' => $loan->id,
            'token' => $unitsByAsset[$staffIndex][$round],
            'confirmation_token' => $confirmation->qr_token,
        ];
    }
}

file_put_contents($outputPath, json_encode(['users' => $benchmarkUsers], JSON_THROW_ON_ERROR), LOCK_EX);

echo "Seeded 1 category, 10 asset types, 1,000 physical units, 10 Petugas, and 100 pending one-unit loans in dwiassets_test.\n";
