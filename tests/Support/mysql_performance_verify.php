<?php

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

$basePath = dirname(__DIR__, 2);
require $basePath.'/vendor/autoload.php';

$app = require $basePath.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (DB::connection()->getDriverName() !== 'mysql' || DB::connection()->getDatabaseName() !== 'dwiassets_test') {
    fwrite(STDERR, "Refusing to inspect a database other than the dedicated dwiassets_test MySQL schema.\n");
    exit(2);
}

$result = [
    'total_units' => DB::table('asset_units')->count(),
    'available_units' => DB::table('asset_units')->where('status', 'tersedia')->where('condition', 'baik')->count(),
    'borrowed_units' => DB::table('asset_units')->where('status', 'dipinjam')->count(),
    'handed_over_loans' => DB::table('loans')->where('status', 'dipinjam')->count(),
    'loan_units' => DB::table('loan_units')->count(),
    'handoff_audit_entries' => DB::table('activity_logs')->where('action', 'loan.handed_over')->count(),
];

echo json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;

if (
    $result['total_units'] !== 1000
    || $result['available_units'] !== 900
    || $result['borrowed_units'] !== 100
    || $result['handed_over_loans'] !== 100
    || $result['loan_units'] !== 100
    || $result['handoff_audit_entries'] !== 100
) {
    fwrite(STDERR, "Benchmark result validation failed; not all 100 handoffs completed exactly once.\n");
    exit(1);
}
