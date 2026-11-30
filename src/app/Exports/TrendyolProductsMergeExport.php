<?php

namespace App\Exports;

use App\Models\Product;
use App\Models\Variation;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

class TrendyolProductsMergeExport implements FromQuery, WithHeadings, WithMapping
{
    public function query(): EloquentBuilder
    {


        return Variation::with('product')
            ->where('source', '=', Product::SOURCE_TRENDYOL)
            ->orderBy('product_id');
    }

    public function headings(): array
    {
        return [
            'شناسه گروه ترندیول',
            'شناسه محصول ترندیول',
            'شناسه تنوع ترندیول',
            'شناسه محصول زیتازی',
            'شناسه تنوع در وب سرویس',
            'شناسه محصول در وب سرویس',
            'مرجع',
            'نام محصول',
            'شناسه تنوع زیتازی',
            'شناسه تنوع ترندیول',
            'قیمت',
            'قیمت ریالی',
            'لینک تنوع',
            'موجودی',
            'سایز',
            'رنگ',
            'برند',
            'منبع',
            'زمان آپدیت',
            'وضعیت',
            'promotion',
            'غیرفعال',
        ];
    }

    public function map($row): array
    {
        /** @var Variation $row */
        return [
            'trendyol_product_group_id' => $row->trendyol_product_group_id,
            'trendyol_product_id' => $row->trendyol_product_id,
            'barcode' => $row->barcode,
            'zitazi_product_id' => $row->product?->own_id,
            'id' => $row->id,
            'product_id' => $row->product_id,
            'base_source' => $row->base_source,
            'product_name' => $row->product?->product_name,
            'zitazi_variation_id' => $row->own_id,
            'sku' => $row->sku,
            'price' => $row->price,
            'rial_price' => $row->rial_price,
            'url' => $row->url,
            'stock' => $row->stock,
            'size' => $row->size,
            'color' => $row->color,
            'brand' => $row->product?->brand,
            'source' => $row->source,
            'updated_at' => $row->updated_at?->toDateTimestring(),
            'status' => $row->status,
            'promotion' => $row->product?->promotion,
            'is_deleted' => $row->is_deleted,
        ];
    }

}
