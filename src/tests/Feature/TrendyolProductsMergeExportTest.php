<?php

namespace Tests\Feature;

use App\Exports\TrendyolProductsMergeDetailExport;
use App\Exports\TrendyolProductsMergeExport;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrendyolProductsMergeExportTest extends TestCase
{
    public function test_export_returns_only_duplicate_trendyol_product_groups(): void
    {
        $this->createProduct('group-a', 'https://www.trendyol.com/product-a', '1001');
        $this->createProduct('group-a', 'https://www.trendyol.com/product-b', '1002');
        $this->createProduct('group-b', 'https://www.trendyol.com/product-c', '1003');

        // Solo product in its group — should NOT appear
        $this->createProduct('group-c', 'https://www.trendyol.com/product-d', '1004');

        $rows = (new TrendyolProductsMergeExport)->collection();

        $this->assertCount(1, $rows);

        $group = $rows->first();
        $this->assertSame('group-a', $group->trendyol_product_group_id);
        $this->assertEquals(2, $group->total);
    }

    public function test_export_filters_groups_by_base_source(): void
    {
        $this->createProduct('group-zitazi', 'https://www.trendyol.com/z1', '3001', Product::ZITAZI);
        $this->createProduct('group-zitazi', 'https://www.trendyol.com/z2', '3002', Product::ZITAZI);

        $this->createProduct('group-satre', 'https://www.trendyol.com/s1', '4001', Product::SATRE);
        $this->createProduct('group-satre', 'https://www.trendyol.com/s2', '4002', Product::SATRE);

        $zitaziRows = (new TrendyolProductsMergeExport(Product::ZITAZI))->collection();
        $satreRows = (new TrendyolProductsMergeExport(Product::SATRE))->collection();

        $this->assertCount(1, $zitaziRows);
        $this->assertSame('group-zitazi', $zitaziRows->first()->trendyol_product_group_id);

        $this->assertCount(1, $satreRows);
        $this->assertSame('group-satre', $satreRows->first()->trendyol_product_group_id);
    }

    public function test_export_headings_match_the_mapped_row_keys(): void
    {
        $this->createProduct('group-x', 'https://www.trendyol.com/product-x', '2001');
        $this->createProduct('group-x', 'https://www.trendyol.com/product-y', '2002');

        $export = new TrendyolProductsMergeExport;
        $row = $export->collection()->first();
        $mapped = $export->map($row);

        $this->assertCount(count($export->headings()), $mapped);
        $this->assertSame('group-x', $mapped['trendyol_product_group_id']);
        $this->assertSame(2, $mapped['total']);
    }

    public function test_detail_export_returns_one_row_per_product_in_duplicate_groups(): void
    {
        $this->createProduct('group-a', 'https://www.trendyol.com/a1', '5001');
        $this->createProduct('group-a', 'https://www.trendyol.com/a2', '5002');
        $this->createProduct('group-c', 'https://www.trendyol.com/c1', '5003');
        $this->createProduct('group-c', 'https://www.trendyol.com/c2', '5004');

        // Solo product in its group — should NOT appear
        $this->createProduct('group-b', 'https://www.trendyol.com/b1', '5005');

        $rows = (new TrendyolProductsMergeDetailExport)->query()->get();

        $this->assertCount(4, $rows);
        $this->assertSame(
            ['group-a', 'group-a', 'group-c', 'group-c'],
            $rows->pluck('trendyol_product_group_id')->all()
        );
    }

    public function test_detail_export_filters_rows_by_base_source(): void
    {
        $this->createProduct('group-zitazi', 'https://www.trendyol.com/z1', '6001', Product::ZITAZI);
        $this->createProduct('group-zitazi', 'https://www.trendyol.com/z2', '6002', Product::ZITAZI);

        $this->createProduct('group-satre', 'https://www.trendyol.com/s1', '6003', Product::SATRE);
        $this->createProduct('group-satre', 'https://www.trendyol.com/s2', '6004', Product::SATRE);

        $rows = (new TrendyolProductsMergeDetailExport(Product::SATRE))->query()->get();

        $this->assertCount(2, $rows);
        $this->assertSame(['group-satre', 'group-satre'], $rows->pluck('trendyol_product_group_id')->all());
        $this->assertSame([Product::SATRE, Product::SATRE], $rows->pluck('base_source')->all());
    }

    public function test_detail_export_headings_match_the_mapped_row_keys(): void
    {
        $this->createProduct('group-x', 'https://www.trendyol.com/product-x', '7001');
        $this->createProduct('group-x', 'https://www.trendyol.com/product-y', '7002');

        $export = new TrendyolProductsMergeDetailExport;
        $row = $export->query()->first();
        $mapped = $export->map($row);

        $this->assertCount(count($export->headings()), $mapped);
        $this->assertSame('group-x', $mapped['trendyol_product_group_id']);
    }

    public function test_groups_command_stores_a_report_for_the_given_source(): void
    {
        Storage::fake('local');

        $this->createProduct('group-a', 'https://www.trendyol.com/a1', '8001');
        $this->createProduct('group-a', 'https://www.trendyol.com/a2', '8002');

        $this->artisan('app:trendyol-merge-groups', ['source' => Product::ZITAZI])
            ->assertSuccessful();

        $files = Storage::disk('local')->allFiles('exports/trendyol-merge');

        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.xlsx', $files[0]);
        $this->assertStringContainsString('merge_tr_groups_zitazi_', $files[0]);
    }

    public function test_products_command_stores_a_report_for_the_given_source(): void
    {
        Storage::fake('local');

        $this->createProduct('group-a', 'https://www.trendyol.com/a1', '9001');
        $this->createProduct('group-a', 'https://www.trendyol.com/a2', '9002');

        $this->artisan('app:trendyol-merge-products', ['source' => Product::SATRE])
            ->assertSuccessful();

        $files = Storage::disk('local')->allFiles('exports/trendyol-merge');

        $this->assertCount(1, $files);
        $this->assertStringEndsWith('.xlsx', $files[0]);
        $this->assertStringContainsString('merge_tr_products_satre_', $files[0]);
    }

    public function test_commands_reject_an_invalid_source(): void
    {
        $this->artisan('app:trendyol-merge-groups', ['source' => 'amazon'])
            ->assertFailed();

        $this->artisan('app:trendyol-merge-products', ['source' => 'amazon'])
            ->assertFailed();
    }

    private function createProduct(
        string $groupId,
        string $trendyolSource,
        string $ownId,
        string $baseSource = Product::ZITAZI,
    ): Product {
        return Product::factory()->create([
            'trendyol_product_group_id' => $groupId,
            'trendyol_source' => $trendyolSource,
            'own_id' => $ownId,
            'base_source' => $baseSource,
        ]);
    }
}
