<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;

uses(LazilyRefreshDatabase::class);

test('administrator sees newest audit entries with actor and entity details', function () {
    $admin = User::factory()->admin()->create();
    $actor = User::factory()->petugas()->create(['name' => 'Petugas Demo']);
    ActivityLog::create([
        'actor_id' => $actor->id,
        'action' => 'loan.requested',
        'entity_type' => 'Loan',
        'entity_id' => 14,
        'description' => 'Pengajuan peminjaman dibuat.',
        'occurred_at' => now()->subHour(),
    ]);
    ActivityLog::create([
        'actor_id' => null,
        'action' => 'loan.expired',
        'entity_type' => 'Loan',
        'entity_id' => 9,
        'description' => 'Pengajuan melewati batas serah terima.',
        'occurred_at' => now(),
    ]);

    $response = $this->actingAs($admin)->get(route('admin.activity-logs.index'));

    $response->assertOk()
        ->assertSee('Petugas Demo')
        ->assertSee('loan.requested')
        ->assertSee('loan.expired')
        ->assertSee('Sistem')
        ->assertSee('Loan #14');

    expect(strpos($response->getContent(), 'loan.expired'))
        ->toBeLessThan(strpos($response->getContent(), 'loan.requested'));
});

test('non-administrators cannot view audit logs', function () {
    $this->actingAs(User::factory()->petugas()->create())
        ->get(route('admin.activity-logs.index'))
        ->assertForbidden();
});
