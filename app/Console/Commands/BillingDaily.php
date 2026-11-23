<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingService;
use App\Services\Billing\RecurringInvoiceService;
use App\Services\Business\ReviewService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('kodesign:billing-daily')]
#[Description('Terbitkan invoice berulang, tandai penawaran kedaluwarsa, kirim pengingat invoice & ulasan.')]
class BillingDaily extends Command
{
    public function handle(BillingService $billing, RecurringInvoiceService $recurring, ReviewService $reviews): int
    {
        $issued = $recurring->generateDue();
        $expired = $billing->expireQuotes();
        $reminded = $billing->sendReminders();
        $reviewReminders = $reviews->sendReminders();

        $this->info("Invoice berulang: {$issued}. Penawaran kedaluwarsa: {$expired}. Pengingat invoice: {$reminded}. Pengingat ulasan: {$reviewReminders}.");

        return self::SUCCESS;
    }
}
