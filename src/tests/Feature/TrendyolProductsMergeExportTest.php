<?php

namespace Tests\Feature;

use App\Exports\TrendyolProductsMergeExport;
use App\Jobs\GenerateTrendyolProductsMergeExportJob;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TrendyolProductsMergeExportTest extends TestCase
{
    public function test_export_returns_only_duplicate_trendyol_product_groups(): void
    {
        Product::factory()->create([
            'trendyol_product_group_id' => 'group-a',
            'trendyol_source' => 'https://www.trendyol.com/product-a',
            'own_id' => '1001',
        ]);

        Product::factory()->create([
            'trendyol_product_group_id' => 'group-a',
            'trendyol_source' => 'https://www.trendyol.com/product-b',
            'own_id' => '1002',
        ]);

        Product::factory()->create([
            'trendyol_product_group_id' => 'group-b',
            'trendyol_source' => 'https://www.trendyol.com/product-c',
            'own_id' => '1003',
        ]);

        // Solo product in its group — should NOT appear
        Product::factory()->create([
            'trendyol_product_group_id' => 'group-c',
            'trendyol_source' => 'https://www.trendyol.com/product-d',
            'own_id' => '1004',
        ]);

        $export = new TrendyolProductsMergeExport;
        $rows = $export->collection();

        $this->assertCount(1, $rows);

        $group = $rows->first();
        $this->assertSame('group-a', $group->trendyol_product_group_id);
        $this->assertEquals(2, $group->total);
    }

    public function test_export_headings_match_the_mapped_row_keys(): void
    {
        Product::factory()->create([
            'trendyol_product_group_id' => 'group-x',
            'trendyol_source' => 'https://www.trendyol.com/product-x',
            'own_id' => '2001',
        ]);

        Product::factory()->create([
            'trendyol_product_group_id' => 'group-x',
            'trendyol_source' => 'https://www.trendyol.com/product-y',
            'own_id' => '2002',
        ]);

        $export = new TrendyolProductsMergeExport;
        $row = $export->collection()->first();
        $mapped = $export->map($row);

        $this->assertCount(count($export->headings()), $mapped);
        $this->assertSame('group-x', $mapped['trendyol_product_group_id']);
        $this->assertSame(2, $mapped['total']);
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
