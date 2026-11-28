<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\FinanceInvoice;
use App\Support\InvoiceCompany;
use Illuminate\Console\Command;

/** Links invoices saved without a company to the one their customer's name, GST or site tells (InvoiceCompany). */
class LinkInvoices extends Command
{
    protected $signature = 'finance:link-invoices {--save : Save the links (without it, only lists them)}';

    protected $description = 'Link invoices that have no company to the company their customer name, GST or site tells';

    public function handle(): int
    {
        $companies = Company::withoutGlobalScopes()->whereNull('deleted_at')->orderBy('establishment_name')->get();
        $linked = $left = 0;
        foreach (FinanceInvoice::withoutGlobalScopes()->whereNull('company_id')->orderBy('invoice_date')->get() as $invoice) {
            $company = InvoiceCompany::guess((array) $invoice->values, $companies);
            $this->line(sprintf('%-12s %s  %-45s -> %s', $invoice->invoice_no, $invoice->invoice_date?->format('d-m-Y'), mb_substr((string) $invoice->customer, 0, 45), $company?->establishment_name ?? '(not told)'));
            if (! $company) {
                $left++;

                continue;
            }
            $linked++;
            if ($this->option('save')) {
                $invoice->forceFill(['company_id' => $company->id])->saveQuietly();
            }
        }
        $this->info(($this->option('save') ? 'Linked ' : 'Would link ')."{$linked}; {$left} left to choose on the invoice.");

        return self::SUCCESS;
    }
}
