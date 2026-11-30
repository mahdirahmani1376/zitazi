<?php

namespace Tests\Feature;

use App\Exports\TrendyolProductsMergeExport;
use App\Jobs\GenerateTrendyolProductsMergeExportJob;
use App\Models\Product;
use App\Models\User;
use App\Models\Variation;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrendyolProductsMergeExportTest extends TestCase
{
    public function test_export_headings_match_the_mapped_row_keys(): void
    {
        $export = new TrendyolProductsMergeExport;

        $product = Product::factory()->create([
            'base_source' => Product::ZITAZI,
            'product_name' => 'Zitazi Product',
            'own_id' => '9001',
            'brand' => 'Brand',
            'promotion' => '10',
        ]);

        $variation = Variation::query()->create([
            'product_id' => $product->id,
            'base_source' => Product::ZITAZI,
            'source' => Product::SOURCE_TRENDYOL,
            'url' => 'https://www.trendyol.com/brand/product-p-123456',
            'own_id' => '5001',
        ]);

        $mapped = $export->map($variation->load('product'));

        $this->assertCount(count($export->headings()), $mapped);
        $this->assertSame('123456', $mapped['trendyol_product_id']);
        $this->assertSame('Zitazi Product', $mapped['product_name']);
    }

    public function test_download_route_queues_the_export_job(): void
    {
        Queue::fake();

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('variations.merge-download'))
            ->assertRedirect();

        Queue::assertPushed(GenerateTrendyolProductsMergeExportJob::class);
    }

    public function test_job_stores_the_report_and_notifies_the_user(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $reportFileName = 'tr_merge_variations_20260101000000.xlsx';

        (new GenerateTrendyolProductsMergeExportJob($user->id, $reportFileName))
            ->handle();

        Storage::disk('local')->assertExists("exports/trendyol-merge/{$reportFileName}");

        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $user->id,
            'notifiable_type' => $user->getMorphClass(),
        ]);
    }

    public function test_download_file_route_rejects_unknown_files(): void
    {
        Storage::fake('local');

        $this->actingAs(User::factory()->create())
            ->get(route('variations.merge-download-file', 'tr_merge_variations_20260101000000.xlsx'))
            ->assertNotFound();
    }

    public function test_download_file_route_serves_the_generated_report(): void
    {
        Storage::fake('local');

        $reportFileName = 'tr_merge_variations_20260101000000.xlsx';
        Storage::disk('local')->put("exports/trendyol-merge/{$reportFileName}", 'content');

        $this->actingAs(User::factory()->create())
            ->get(route('variations.merge-download-file', $reportFileName))
            ->assertOk()
            ->assertDownload($reportFileName);
    }
}
