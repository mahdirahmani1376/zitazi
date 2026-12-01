<?php

namespace App\Exports;

use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class TrendyolProductsMergeExport implements FromCollection, WithHeadings, WithMapping
{
    public function collection(): Collection
    {
        return Product::query()
            ->select([
                DB::raw('count(own_id) as total'),
                'trendyol_product_group_id',
                DB::raw('group_concat(own_id) as woocommerce_ids'),
            ])
            ->whereNotNull('trendyol_product_group_id')
            ->where(function ($query) {
                $query->whereNotNull('trendyol_source')
                    ->orWhereRaw("trim(trendyol_source) != ''");
            })
            ->groupBy('trendyol_product_group_id')
            ->having('total', '>', 1)
            ->orderBy('total', 'desc')
            ->get();
    }

    public function headings(): array
    {
        return [
            'trendyol_product_group_id',
            'total',
            'woocommerce_ids',
        ];
    }

    public function map($row): array
    {
        return [
            'trendyol_product_group_id' => $row->trendyol_product_group_id,
            'total' => $row->total,
            'woocommerce_ids' => $row->woocommerce_ids,
        ];
    }
}
