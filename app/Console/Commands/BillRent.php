<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\RentBillingService;
use Illuminate\Console\Command;

class BillRent extends Command
{
    protected $signature = 'calyx:bill-rent
                            {--month= : Month to bill as YYYY-MM (default: this month)}
                            {--owner= : Only this owner user id (default: every owner)}
                            {--dry-run : Show who would be billed without creating or emailing anything}';

    protected $description = 'Create this month\'s rent invoice for every active tenant who does not have one yet (no tax)';

    public function handle(RentBillingService $billing)
    {
        $month = RentBillingService::parseMonth($this->option('month'));
        $owners = User::where('role', USER_ROLE_OWNER)
            ->when($this->option('owner'), fn ($q, $id) => $q->where('id', $id))
            ->pluck('id');

        foreach ($owners as $ownerId) {
            $result = $this->option('dry-run')
                ? $billing->preview($ownerId, $month) + ['created' => 0]
                : $billing->run($ownerId, $month);

            $this->info(sprintf(
                'Owner #%d, %s: %s %d tenant(s), %s; skipped %d; emailed %d.',
                $ownerId, $result['label'], $this->option('dry-run') ? 'would bill' : 'billed',
                $this->option('dry-run') ? count($result['bill']) : $result['created'],
                number_format($result['total'], 2), count($result['skip']), $result['emailed'] ?? 0
            ));
            foreach ($result['bill'] as $row) {
                if ($row['note']) {
                    $this->line("  ! {$row['tenant']} ({$row['property']} {$row['unit']}): {$row['note']}");
                }
            }
        }
        return self::SUCCESS;
    }
}
