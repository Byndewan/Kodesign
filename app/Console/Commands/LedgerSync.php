<?php

namespace App\Console\Commands;

use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Services\Accounting\Ledger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('kodesign:ledger-sync')]
#[Description('Pastikan semua invoice, pembayaran, dan pengeluaran sudah dijurnal (aman dijalankan berulang).')]
class LedgerSync extends Command
{
    public function handle(Ledger $ledger): int
    {
        PaymentAccount::query()->each(fn (PaymentAccount $a) => $ledger->ledgerFor($a));

        $count = 0;
        Invoice::query()->where('status', '!=', 'draft')->orderBy('id')->each(function (Invoice $invoice) use ($ledger, &$count) {
            $ledger->syncInvoice($invoice);
            $count++;
        });
        Payment::query()->orderBy('id')->each(function (Payment $payment) use ($ledger, &$count) {
            $ledger->syncPayment($payment);
            $count++;
        });
        Expense::query()->orderBy('id')->each(function (Expense $expense) use ($ledger, &$count) {
            $ledger->syncExpense($expense);
            $count++;
        });

        $this->info("{$count} dokumen dicek & dijurnal.");

        return self::SUCCESS;
    }
}
