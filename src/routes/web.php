<?php

use App\Actions\ProductCompareAction;
use App\Actions\Top100Action;
use App\DTO\ZitaziUpdateDTO;
use App\Enums\ImportStatusEnum;
use App\Exports\NullVariationExport;
use App\Exports\OutOfStockExport;
use App\Exports\ProductExport;
use App\Exports\SatreVariationExport;
use App\Exports\SyncLogExport;
use App\Exports\TorobProductsExport;
use App\Exports\UnAvailableVariationExport;
use App\Exports\VariationExport;
use App\Imports\ImportVariationsAction;
use App\Jobs\GenerateImportReportJob;
use App\Jobs\GenerateTrendyolProductsMergeExportJob;
use App\Jobs\NotifyUserOfCompletedExportJob;
use App\Jobs\SeedJob;
use App\Jobs\SeedVariationsForProductJob;
use App\Jobs\SyncZitaziJob;
use App\Jobs\UpdateJob;
use App\Models\ImportBatch;
use App\Models\Product;
use App\Models\Report;
use App\Models\TorobProduct;
use App\Models\Variation;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

Route::get('/', function () {
    return redirect('/admin');
});

Route::get('/report', function () {
    $uniqueCats = Report::query()
        ->whereNotNull('zitazi_category')
        ->distinct()
        ->pluck('zitazi_category');

    $data = [];

    foreach ($uniqueCats as $category) {
        $digikala = Report::query()
            ->where('zitazi_category', $category)
            ->where('source', 'digikala')
            ->latest('created_at')
            ->first();

        $digikala->setAttribute('top_digikala_sub_categories', $digikala->topDigikalaSubCategories());

        $torob = Report::query()
            ->where('zitazi_category', $category)
            ->where('source', 'torob')
            ->latest('created_at')
            ->first();

        $torob->setAttribute('top_torob_sub_categories', $digikala->topTorobSubCategories());

        $data[$category] = [
            'digikala' => $digikala,
            'torob' => $torob,
        ];
    }

    return view('report', [
        'data' => $data,
    ]);

})->name('products.report');

Route::get('/compare', ProductCompareAction::class)->name('products.compare');

Route::get('/product-download', function () {
    $now = now()->toDateTimeString();

    return Excel::download(new ProductExport, "products_{$now}.xlsx");
})->name('products.download');

Route::get('/tr-merge-download', function () {
    $reportFileName = 'merge_tr_products_'.now()->format('Y_m_d_h_i_s').'.xlsx';

    GenerateTrendyolProductsMergeExportJob::dispatch(auth()->id(), $reportFileName);

    Notification::make()
        ->title('گزارش مرج ترندیول در حال آماده‌سازی است')
        ->body('پس از آماده شدن فایل، از طریق اعلان‌ها قابل دانلود خواهد بود.')
        ->success()
        ->sendToDatabase(auth()->user());

    return back();
})
    ->middleware('auth')
    ->name('variations.merge-download');

Route::get('/tr-merge-download/{reportFileName}', function (string $reportFileName) {
    $reportPath = "exports/trendyol-merge/{$reportFileName}";

    abort_unless(
        preg_match('/^tr_merge_variations_\d{14}\.xlsx$/', $reportFileName) === 1,
        404
    );

    abort_unless(
        Storage::disk('local')->exists($reportPath),
        404
    );

    return Storage::disk('local')->download(
        $reportPath,
        $reportFileName
    );
})
    ->middleware('auth')
    ->name('variations.merge-download-file');

Route::get('products', function () {
    return view('product');
});

Route::get('dashboard', function () {
    return view('dashboard');
});

Route::get('/update-products', function () {
    if (Cache::has('special-link-lock')) {
        return back()->with('success', 'آپدیت محصولات در حال انجام است');
    }

    Cache::put('special-link-lock', true, 3600 * 3);

    UpdateJob::dispatch();

    return back()->with('success', 'آپدیت محصولات در حال انجام است');

})->name('products.update');

Route::get('top-100', Top100Action::class)->name('top-100');

Route::get('/zitazi-variation-download', function () {
    $now = now()->toDateTimeString();

    return Excel::download(new VariationExport, "zitazi-variations_{$now}.xlsx");
})->name('variations.download');

Route::get('/satre-variation-download', function () {
    $now = now()->toDateTimeString();

    return Excel::download(new SatreVariationExport, "satre-variations_{$now}.xlsx");
})->name('satre-variations.download');

Route::get('/null-variation-download', function () {
    $now = now()->toDateTimeString();

    return Excel::download(new NullVariationExport, "null_variations_{$now}.xlsx");
})->name('null-variations.download');

Route::get('/torob-products', function () {
    return view('torob-products', [
        'data' => TorobProduct::all(),
    ]);
})->name('torob-products.index');

Route::get('/download-torob-products', function () {
    $now = now()->toDateTimeString();

    return Excel::download(new TorobProductsExport, "variations_{$now}.xlsx");
})->name('torob-products.download');

Route::get('ci-cd', function () {
    return 'hello ci-cd';
});

Route::get('redis-test', function () {
    Redis::set('test', 'Hello, Redis!');
    echo Redis::get('test');
});

Route::get('/sync-logs-download', function () {
    $now = now()->toDateTimeString();

    return Excel::download(new SyncLogExport, "sync_logs_{$now}.xlsx");
})->name('sync-logs.download');

Route::get('/out-of-stock-logs-download', function () {
    $now = now()->toDateTimeString();

    return Excel::download(new OutOfStockExport, "sync_logs_{$now}.xlsx");
})->name('out-of-stock-logs.download');

Route::get('/unavailable-download', function () {
    $now = now()->toDateTimeString();

    return Excel::download(new UnAvailableVariationExport, "unavailable_variations_{$now}.xlsx");
})->name('unavailable-variations.download');

Route::post('update-product', function (Request $request) {
    $product = Product::with('variations')->where([
        'own_id' => $request->get('own_id'),
        'base_source' => Product::ZITAZI,
    ])->firstOrFail();

    if (! $product->belongsToTrendyol()) {
        return back()->withErrors([
            'message' => 'فقط محصولات ترندیول قابلیت سینک لحظه ای دارند',
        ]);
    }

    SeedVariationsForProductJob::dispatchSync($product);
    foreach ($product->variations as $variation) {
        if ($variation->status == Variation::AVAILABLE) {
            $updateData = ZitaziUpdateDTO::createFromArray([
                'stock_quantity' => $variation->stock,
                'price' => $variation->rial_price,
            ]);
        } else {
            $updateData = ZitaziUpdateDTO::createFromArray([
                'stock_quantity' => 0,
            ]);
        }
        SyncZitaziJob::dispatchSync($variation, $updateData);
    }

    return back()->with('success', 'آپدیت محصول انجام شد');
})->name('product.update');

Route::post('seed-products', function () {
    dispatch(new SeedJob)->onQueue('sync')->afterResponse();

    return back()->with('success', 'بازخوانی محصولات در حال انجام است لطفا ۱۰ دقیقه صبر کنید');
})->name('products.seed');

Route::get('/movie', function () {
    $url = Storage::disk('local')->get('video_url.txt');

    return redirect(trim($url));
});

Route::match(['get', 'post'], '/submit-video', function (Request $request) {
    if ($request->isMethod('post')) {
        $url = $request->input('url');
        Storage::disk('local')->put('video_url.txt', $url);

        return '✅ Video link saved.';
    }

    return view('submit-video');
});

Route::post('variation-delete', function (Request $request) {
    $variation = Variation::firstWhere([
        'own_id' => $request->get('variation_own_id'),
    ]);
    if (! $variation) {
        return back()->with('success', 'تنوعی یافت نشد');
    }

    $updateData = ZitaziUpdateDTO::createFromArray([
        'stock_quantity' => 0,
    ]);

    SyncZitaziJob::dispatchSync($variation, $updateData);

    $variation->update([
        'is_deleted' => true,
    ]);

    return back()->with('success', 'تنوع غیر فعال شد');
})->name('variation.delete');

Route::get('/health-check', function () {
    Schema::getTables();

    Illuminate\Support\Facades\Cache::set('test', 'test');
    Redis::get('test');

    Illuminate\Support\Facades\Cache::delete('test');

    Log::info('health check is ok');
    Log::error('health check error is ok');

    return response()->json([
        'health' => 'ok',
    ]);
});
// http://zitazi-monitoring.ir
// 123@Qwer
// admin@local.com
//

Route::get('command', function (Request $request) {
    return Artisan::call($request->get('command'));
})->middleware('auth');

Route::match(['get', 'post'], '/file', function (Request $request) {
    if ($request->isMethod('post')) {
        $file = $request->file('file');
        Storage::disk('local')->put($file->getClientOriginalName(), $file->getContent());

        return '✅ File saved.';
    }

    return view('files');
})->middleware('auth')->name('files');

Route::get('retry-failed-tr', function () {
    $trFailed = Product::query()
        ->select('id')
        ->whereHas('logs', function ($q) {
            $q
                ->where('message', 'no variants found for product')
                ->where('created_at', '>', now()->subDay());
        })
        ->whereNotNull('trendyol_source')
        ->whereRaw('trim(trendyol_source) != ""')
        ->get();

    Redis::pipeline(function ($pipe) use ($trFailed) {
        foreach ($trFailed as $product) {
            $pipe->rpush(
                config('queue.TR_QUEUE_IN'),
                json_encode([
                    'product' => $product->getTrendyolQueueScrapeData(),
                    'bulk' => true,
                ])
            );
        }
    });
});

Route::post('import', function (Request $request) {
    $request->validate([
        'file' => 'required|mimes:xlsx,csv,xls',
    ]);

    $user = auth()->user();

    /*
     * IMPORTANT:
     *
     * Store the original file ourselves.
     * The queued import should not depend on the temporary
     * uploaded file from the HTTP request.
     */
    $sourcePath = $request->file('file')->store(
        'imports/originals',
        'local'
    );

    $file = $request->file('file');

    $sourcePath = Storage::drive('local')->putFileAs('imports/originals', $file, $file->getClientOriginalName());

    $batch = ImportBatch::create([
        'user_id' => $user->id,
        'original_filename' => $file->getClientOriginalName(),
        'source_path' => $sourcePath,
        'status' => ImportStatusEnum::PENDING,
    ]);

    (new ImportVariationsAction($batch->id))
        ->queue(
            Storage::disk('local')->path($sourcePath)
        )
        ->allOnQueue('import')
        ->chain([
            (new GenerateImportReportJob($batch->id))
                ->onQueue('import'),

            (new NotifyUserOfCompletedExportJob($batch->id))
                ->onQueue('import'),
        ]);

    Notification::make()
        ->title('Import started')
        ->body(
            'فایل برای پردازش در صف قرار گرفت. پس از اتمام نتیجه اطلاع داده می‌شود.'
        )
        ->success()
        ->sendToDatabase($user);

    return back();
})
    ->middleware('auth')
    ->name('variations.import');

Route::get('/import/{importBatch}/report', function (ImportBatch $importBatch) {
    abort_unless(
        $importBatch->status === ImportStatusEnum::COMPLETED
        && $importBatch->report_path,
        404
    );

    abort_unless(
        Storage::disk('local')->exists($importBatch->report_path),
        404
    );

    return Storage::disk('local')->download(
        $importBatch->report_path,
        'import_result_'.$importBatch->id.'.xlsx'
    );
})
    ->middleware('auth')
    ->name('variations.import-report');
