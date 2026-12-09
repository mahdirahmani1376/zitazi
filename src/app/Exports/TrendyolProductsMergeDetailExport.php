<?php

namespace App\Exports;

use App\Models\Product;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class TrendyolProductsMergeDetailExport implements FromQuery, WithHeadings, WithMapping
{
    public function __construct(private readonly ?string $baseSource = null) {}

    public function query(): EloquentBuilder
    {
        $duplicateGroups = Product::query()
            ->select('trendyol_product_group_id')
            ->whereNotNull('trendyol_product_group_id')
            ->when($this->baseSource !== null, fn ($query) => $query->where('base_source', $this->baseSource))
            ->where(function ($query) {
                $query->whereNotNull('trendyol_source')
                    ->orWhereRaw("trim(trendyol_source) != ''");
            })
            ->groupBy('trendyol_product_group_id')
            ->havingRaw('count(own_id) > 1');

        return Product::query()
            ->when($this->baseSource !== null, fn ($query) => $query->where('base_source', $this->baseSource))
            ->whereIn('trendyol_product_group_id', $duplicateGroups)
            ->orderBy('trendyol_product_group_id')
            ->orderBy('trendyol_product_id');
    }

    public function headings(): array
    {
        return [
            'trendyol_product_group_id',
            'trendyol_product_id',
            'woocommerce_id',
            'trendyol_source',
            'product_name',
        ];
    }

    public function map($row): array
    {
        /** @var Product $row */
        return [
            'trendyol_product_group_id' => $row->trendyol_product_group_id,
            'trendyol_product_id' => $row->trendyol_product_id,
            'woocommerce_id' => $row->own_id,
            'trendyol_source' => $row->trendyol_source,
            'product_name' => $row->product_name,
        ];
    }
}
