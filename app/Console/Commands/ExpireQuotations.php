<?php

namespace App\Console\Commands;

use App\Services\QuotationService;
use Illuminate\Console\Command;

class ExpireQuotations extends Command
{
    protected $signature = 'quotations:expire';

    protected $description = 'Tandai penawaran yang melewati masa berlaku sebagai kedaluwarsa';

    public function handle(QuotationService $service): int
    {
        $this->info("{$service->expireOverdue()} penawaran ditandai kedaluwarsa.");

        return self::SUCCESS;
    }
}
