<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Variation;
use Illuminate\Console\Command;

class FillTrendyolProductFieldsCommand extends Command
{
    protected $signature = 'fill:trendyol-product-fields';

    protected $description = 'Backfill trendyol_product_group_id and trendyol_product_id from variations onto the products table';

    public function handle(): void
    {
        $this->components->info('Gathering Trendyol variation data...');

        $variationQuery = Variation::where('source', Product::SOURCE_TRENDYOL);
        $totalVariations = $variationQuery->count();

        if ($totalVariations === 0) {
            $this->components->info('No Trendyol variations found. Nothing to do.');

            return;
        }

        $this->line(sprintf('Found <options=bold>%s</> Trendyol variations.', number_format($totalVariations)));

        $bar = $this->output->createProgressBar($totalVariations);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% | %elapsed:6s% elapsed');
        $bar->start();

        $array = [];

        foreach ($variationQuery->cursor() as $variation) {
            $array[$variation->product_id]['trendyol_product_group_id'] = $variation->trendyol_product_group_id;
            $array[$variation->product_id]['trendyol_product_id'] = $variation->trendyol_product_id;

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $productCount = count($array);
        $this->components->info(sprintf(
            'Collected data for <options=bold>%s</> unique product(s). Now updating products table...',
            number_format($productCount),
        ));

        $updateBar = $this->output->createProgressBar($productCount);
        $updateBar->setFormat(' %current%/%max% [%bar%] %percent:3s%% | %elapsed:6s% elapsed');
        $updateBar->start();

        foreach ($array as $productId => $values) {
            $product = Product::find($productId);

            if ($product === null) {
                $this->newLine();
                $this->warn(sprintf('Product ID %s not found — skipping.', $productId));
                $updateBar->advance();

                continue;
            }

            $product->update([
                'trendyol_product_group_id' => $values['trendyol_product_group_id'],
                'trendyol_product_id' => $values['trendyol_product_id'],
            ]);

            $updateBar->advance();
        }

        $updateBar->finish();
        $this->newLine(2);

        $this->components->info('Trendyol product fields populated successfully.');
    }
}
