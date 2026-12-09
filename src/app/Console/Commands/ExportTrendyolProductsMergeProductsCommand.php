<?php

namespace App\Console\Commands;

use App\Exports\TrendyolProductsMergeDetailExport;
use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ExportTrendyolProductsMergeProductsCommand extends Command
{
    protected $signature = 'app:trendyol-merge-products
        {source : Destination store to export (zitazi|satre)}';

    protected $description = 'Export duplicated Trendyol products as one row per product for a destination store';

    public function handle(): int
    {
        $source = $this->normalizeSource((string) $this->argument('source'));

        if ($source === null) {
            $this->error('Invalid source ['.$this->argument('source').']. Allowed values: '.implode(', ', [Product::ZITAZI, Product::SATRE]));

            return self::FAILURE;
        }

        $fileName = "merge_tr_products_{$source}_".now()->format('Y_m_d_H_i_s').'.xlsx';
        $path = "exports/trendyol-merge/{$fileName}";

        if (! Excel::store(new TrendyolProductsMergeDetailExport($source), $path, 'local')) {
            $this->error('Failed to store the report.');

            return self::FAILURE;
        }

        $this->info('Report stored at: '.Storage::disk('local')->path($path));

        return self::SUCCESS;
    }

    private function normalizeSource(string $source): ?string
    {
        if (trim($source) === '') {
            return null;
        }

        $source = strtolower(trim($source));

        return in_array($source, [Product::ZITAZI, Product::SATRE], true) ? $source : null;
    }
}
