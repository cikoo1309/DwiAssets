<?php

namespace App\Console\Commands;

use App\Services\LoanWorkflowService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('loans:expire-pending')]
#[Description('Expire loan requests that were not processed on their request date.')]
class ExpirePendingLoanRequests extends Command
{
    public function handle(LoanWorkflowService $workflow): int
    {
        $expiredCount = $workflow->expirePendingRequests();

        $this->info("Expired {$expiredCount} pending loan request(s).");

        return self::SUCCESS;
    }
}
