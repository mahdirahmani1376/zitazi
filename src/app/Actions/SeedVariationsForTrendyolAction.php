<?php

namespace App\Actions;

use App\DTO\ZitaziUpdateDTO;
use App\Exceptions\UnsupportedCurrencyException;
use App\Jobs\SyncZitaziJob;
use App\Models\Currency;
use App\Models\Product;
use App\Models\Variation;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;

class SeedVariationsForTrendyolAction
{
    public function execute($response, $bulk = false): void
    {
        // 2716 id for trendyol and torob
        // 1071444 for only trendyol
        // 1078696 for only decathlon
        // 8304 for deleted decathlon and torob
        // 1075556 for decathlon and only zitazi torob
        // 1075639 for decathlon and torob both
        // 3603 only torob with no rival
        // 3603 only torob
        // 4307 only torob with no sellers
        // 4530 elele + torob
        // todo ممکنه تنوع ها با ترب فرق کنن

        $queue = $bulk ? 'bulk-sync-products' : 'sync-products';

        $data = data_get($response, 'response_data.result.variants', []);
        $attributes = data_get($response, 'response_data.result.attributes', []);

        $color = null;
        foreach ($attributes as $attribute) {
            if (data_get($attribute, 'key.id') === 348) {
                $color = data_get($attribute, 'value.name');
            }
        }

        $product = Product::find($response['product_id']);

        if (empty($data)) {
            LogManager::LogProduct($product, 'no variants found for product', [
                'product_id' => $product->id,
                'product_own_id' => $product->own_id,
            ]);

            foreach ($product->variations as $variation) {
                $updateData = ZitaziUpdateDTO::createFromArray([
                    'stock_quantity' => 0,
                ]);

                $variation->update([
                    'status' => Variation::UNAVAILABLE_ON_SOURCE_SITE,
                    'stock' => 0,
                ]);

                SyncZitaziJob::dispatch($variation, $updateData)->onQueue($queue);
            }

            return;
        }

        $itemType = count($data) > 1 ? Product::VARIATION_UPDATE : Product::PRODUCT_UPDATE;

        try {
            $logVariationForTorobChange = false;
            $originalPrice = false;
            $lowestPossiblePrice = null;
            $trendyol_product_group_id = data_get($response,'response_data.result.productGroupId');
            $trendyol_product_id = data_get($response,'response_data.result.id');


            if (strtolower(data_get($response, 'response_data.result.merchantListing.winnerVariant.price.currency')) !== 'try') {
                UnsupportedCurrencyException::throwException();
            }

            $availableVariations = [];
            foreach ($data as $item) {
                $price = $item['price']['value'];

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

                if ($product->min_price && $rialPrice < $product->min_price) {
                    LogManager::logProduct($product, 'product hits min price', [
                        'min_price' => $product->min_price,
                        'recommenced_price' => $rialPrice,
                    ]);
                    $rialPrice = $product->min_price;
                }

                $variation = Variation::updateOrCreate([
                    'item_number' => $item['itemNumber'],
                ], [
                    'size' => $item['value'] ?? null,
                    'price' => $price,
                    'rial_price' => $rialPrice,
                    'stock' => ! empty($item['inStock']) ? 88 : 0,
                    'barcode' => $item['barcode'],
                    'color' => $color,
                    'url' => Product::PRODUCT_UPDATE ? $product->trendyol_source : data_get($item, 'merchantListing.otherMerchants.0.url', $product->trendyol_source),
                    'sku' => $response['result']['id'] ?? null,
                    'product_id' => $product->id,
                    'source' => Product::SOURCE_TRENDYOL,
                    'item_type' => $itemType,
                    'status' => Variation::AVAILABLE,
                    'base_source' => $product->base_source,
                    'updated_at' => now()->toDateTimeString(),
                    'trendyol_product_group_id' => $trendyol_product_group_id,
                    'trendyol_product_id' => $trendyol_product_id,
                ]);

                if ($logVariationForTorobChange) {
                    LogManager::logVariation($variation, 'torob decrease step', [
                        'original_price' => $originalPrice,
                        'decreased_price' => $rialPrice,
                        'lowest_possible_price' => $lowestPossiblePrice,
                        'rival_price' => $product->rival_min_price,
                    ]);
                }

                $availableVariations[] = $item['itemNumber'];

                $updateData = ZitaziUpdateDTO::createFromArray([
                    'stock_quantity' => $variation->stock,
                    'price' => $rialPrice,
                ]);

                SyncZitaziJob::dispatch($variation, $updateData)->onQueue($queue);

            }

            $unavailableOnSourceSiteVariations = Variation::query()
                ->where(function (Builder $q) use ($availableVariations) {
                    $q
                        ->whereNotIn('item_number', $availableVariations)
                        ->orWhereNull('item_number');
                })
                ->where('product_id', $product->id)
                ->where('source', Product::SOURCE_TRENDYOL)
                ->where('base_source', $product->base_source)
                ->get();

            $unavailableOnSourceSiteVariations->each(function (Variation $variation) use ($itemType, $availableVariations, $queue) {

                LogManager::logProduct($variation->product, 'variation not found on source site', [
                    'available_variations' => $availableVariations,
                    'variation' => $variation,
                ]);

                if ($itemType === Product::VARIATION_UPDATE) {
                    $updateData = ZitaziUpdateDTO::createFromArray([
                        'stock_quantity' => 0,
                    ]);

                    $variation->update([
                        'status' => Variation::UNAVAILABLE_ON_SOURCE_SITE,
                        'stock' => 0,
                    ]);

                    SyncZitaziJob::dispatch($variation, $updateData)->onQueue($queue);
                }

                $variation->delete();

                return 1;
            });
        } catch (UnsupportedCurrencyException $e) {
            LogManager::logProduct($product, 'invalid currency for product', [
                'product_id' => $product,
            ]);

            foreach ($product->variations as $variation) {
                $updateData = ZitaziUpdateDTO::createFromArray([
                    'stock_quantity' => 0,
                ]);

                $variation->update([
                    'status' => Variation::INVALID_CURRENCY,
                    'stock' => 0,
                ]);

                SyncZitaziJob::dispatch($variation, $updateData)->onQueue($queue);

                return;
            }
        } catch (Exception $e) {
            Log::error('seed variation for trendyol error', [
                'error' => $e->getMessage(),
                'product_id' => $product->id,
            ]);
            LogManager::LogProduct($product, 'error-seed-variations', [
                'product_id' => $product->id,
                'product_own_id' => $product->own_id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
