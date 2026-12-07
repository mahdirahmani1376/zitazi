<?php

namespace App\Actions;

use App\DTO\ZitaziUpdateDTO;
use App\Exceptions\UnsupportedCurrencyException;
use App\Jobs\SyncZitaziJob;
use App\Models\Currency;
use App\Models\Product;
use App\Models\SyncLog;
use App\Models\Variation;
use Illuminate\Database\Eloquent\Builder;

class SeedVariationsForDecathlonAction
{
    public function execute($result, $bulk = false): void
    {
        $queue = $bulk ? 'bulk-sync-products' : 'sync-products';

        $product = Product::find($result['product_id']);

        $variationsRawData = $result['response_data'];
        $itemType = Product::PRODUCT_UPDATE;

        if (count($variationsRawData) > 1) {
            $itemType = Product::VARIATION_UPDATE;
        }

        $availableVariations = [];
        foreach ($variationsRawData as $variationRawData) {
            $url = $variationRawData['url'];
            $color = $variationRawData['color'] ?? null;
            if ($color === null) {
                parse_str(parse_url($url, PHP_URL_QUERY) ?? '', $query);
                $color = $query['c'] ?? null;
            }

            $price = $variationRawData['price'];

            try {
                if (strtolower($variationRawData['priceCurrency']) !== 'try') {
                    UnsupportedCurrencyException::throwException();
                }

                $logVariationForTorobChange = false;
                $originalPrice = false;
                $lowestPossiblePrice = null;

                $rialPrice = Currency::convertToRial(
                    $price,
                    $product->getRatio()
                );

                $rivalMinPrice = $product->rival_min_price;
                if ($rivalMinPrice && $product->belongsToTorob()) {
                    $lowestPossiblePrice = Currency::convertToRial(
                        $price,
                        1.30
                    );

                    $highestPossiblePrice = Currency::convertToRial(
                        $price,
                        1.60
                    );

                    $priceDecreaseStep = $rivalMinPrice * (99.5 / 100);

                    $recommendedPrice = Currency::prettify($priceDecreaseStep);

                    $logVariationForTorobChange = true;

                    if ($recommendedPrice >= $lowestPossiblePrice) {
                        $originalPrice = $rialPrice;
                        $rialPrice = $recommendedPrice;
                    } else {
                        $rialPrice = $lowestPossiblePrice;
                    }

                    if ($rialPrice > $highestPossiblePrice) {
                        LogManager::logProduct($product, 'product got its max price', [
                            'highest_possible_price' => $highestPossiblePrice,
                            'recommenced_price' => $rialPrice,
                        ]);
                        $rialPrice = $highestPossiblePrice;
                    }
                }
            } catch (UnsupportedCurrencyException $e) {
                LogManager::logProduct($product, 'invalid currency for product', [
                    'product_id' => $product,
                ]);

                foreach ($product->variations as $variation) {
                    $updateData = ZitaziUpdateDTO::createFromArray([
                        'stock_quantity' => 0,
                        'price' => $variation->rial_price,
                    ]);

                    $variation->update([
                        'status' => Variation::INVALID_CURRENCY,
                        'stock' => 0,
                    ]);

                    SyncZitaziJob::dispatch($variation, $updateData)->onQueue($queue);
                }

                return;
            }


            if ($product->min_price && $rialPrice < $product->min_price) {
                LogManager::logProduct($product, 'product hits min price', [
                    'min_price' => $product->min_price,
                    'recommenced_price' => $rialPrice,
                ]);
                $rialPrice = $product->min_price;
            }

            $createData = [
                'product_id' => $product->id,
                'price' => $price,
                'url' => $variationRawData['url'],
                'stock' => $variationRawData['stock'],
                'size' => $variationRawData['size'],
                'sku' => $variationRawData['sku'],
                'source_product_id' => $variationRawData['decathlon_product_id'],
                'source_variation_id' => $variationRawData['source_variation_id'],
                'color' => $color,
                'rial_price' => $rialPrice,
                'source' => Product::SOURCE_DECATHLON,
                'item_type' => $itemType,
                'status' => Variation::AVAILABLE,
                'updated_at' => now()->toDateTimeString(),
            ];

            $availableVariations[] = $variationRawData['sku'];

            $variation = Variation::updateOrCreate([
                'source_product_id' => $variationRawData['decathlon_product_id'],
                'source_variation_id' => $variationRawData['source_variation_id'],
                'sku' => $variationRawData['sku'],
            ], $createData);

            if ($logVariationForTorobChange) {
                LogManager::logVariation($variation, 'torob decrease step', [
                    'original_price' => $originalPrice,
                    'decreased_price' => $rialPrice,
                    'lowest_possible_price' => $lowestPossiblePrice,
                    'rival_price' => $product->rival_min_price,
                ]);
            }

            $updateData = ZitaziUpdateDTO::createFromArray([
                'stock_quantity' => $variation->stock,
                'price' => $rialPrice,
            ]);

            SyncZitaziJob::dispatch($variation, $updateData)->onQueue($queue);

            $oldStock = $variation->stock;
            $oldPrice = $variation->rial_price;
            if ($oldStock != $variation->stock || $oldPrice != $variation->rial_price) {
                $data = [
                    'old_stock' => $oldStock,
                    'new_stock' => $variation->stock,
                    'old_price' => $oldPrice,
                    'new_price' => $variation->rial_price,
                    'variation_own_id' => $variation->own_id,
                    'product_own_id' => $variation->product->own_id,
                ];

                SyncLog::create($data);
            }

        }

        $defaultVariation = $product->defaultVariation();

        if (! empty($defaultVariation)) {
            $price = $defaultVariation->price;
            $rialPrice = $defaultVariation->rial_price;
            $minPrice = $rialPrice * 1.2;
            $stock = $defaultVariation->stock;

            $product->update([
                'min_price' => $minPrice,
                'rial_price' => $rialPrice,
                'price' => $price,
                'stock' => $stock,
            ]);
        }

        $unavailableOnSourceSiteVariations = Variation::query()
            ->where(function (Builder $q) use ($availableVariations) {
                $q
                    ->whereNotIn('sku', $availableVariations)
                    ->orWhereNull('sku');
            })
            ->where('product_id', $product->id)
            ->where('source', Product::SOURCE_DECATHLON)
            ->get();

        $unavailableOnSourceSiteVariations->each(function (Variation $variation) use ($itemType, $availableVariations, $queue) {

            LogManager::logProduct($variation->product, 'variation not found on source site', [
                'available_variations' => $availableVariations,
                'variation' => $variation,
            ]);

            if ($itemType === Product::VARIATION_UPDATE) {
                $updateData = ZitaziUpdateDTO::createFromArray([
                    'stock_quantity' => 0,
                    'price' => $variation->rial_price,
                ]);

                $variation->update([
                    'status' => Variation::UNAVAILABLE_ON_SOURCE_SITE,
                    'stock' => 0,
                ]);

                SyncZitaziJob::dispatch($variation, $updateData)->onQueue($queue);

            }

            $variation->delete();

        }
        );

    }
}
