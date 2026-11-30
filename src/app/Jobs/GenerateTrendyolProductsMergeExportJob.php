<?php

namespace App\Jobs;

use App\Exports\TrendyolProductsMergeExport;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Maatwebsite\Excel\Facades\Excel;

class GenerateTrendyolProductsMergeExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 3600;

    public function __construct(
        public readonly int $userId,
        public readonly string $reportFileName,
    ) {}

    public function handle(): void
    {
        $stored = Excel::store(
            new TrendyolProductsMergeExport,
            $this->getReportPath(),
            'local'
        );

        if (! $stored) {
            return;
        }

        $user = User::find($this->userId);

        if ($user === null) {
            return;
        }

        Notification::make()
            ->title('گزارش مرج ترندیول آماده شد')
            ->body('فایل اکسل گزارش مرج ترندیول آماده دانلود است.')
            ->success()
            ->actions([
                Action::make('download')
                    ->label('دانلود گزارش')
                    ->url(route('variations.merge-download-file', $this->reportFileName))
                    ->button(),
            ])
            ->sendToDatabase($user);
    }

    public function getReportPath(): string
    {
        return "exports/trendyol-merge/{$this->reportFileName}";
    }
}
