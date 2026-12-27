<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Traits\HasConfigurableOrder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Tile extends Model
{
    use \App\Models\Traits\SearchesText;
    use SoftDeletes;
    use HasFactory;
    use HasConfigurableOrder;

    protected $fillable = [
        'languagepackid',
        'value',
        'upper',
        'type',
        'file_id',
        'stage',
        'or_1',
        'or_2',
        'or_3',
        'type2',
        'file2_id',
        'stage2',
        'type3',
        'file3_id',
        'stage3',
    ];

    public function scopeAppOrder(Builder $query): Builder
    {
        return $query->orderByRaw('COALESCE(app_order, id)')->orderBy('id');
    }

    public function scopeTileViewOrder(Builder $query, LanguagePack $languagePack): Builder
    {
        return static::getOrderByValue($languagePack, 'tile_orderby', 'id') === 'value'
            ? $query->orderBy('value')->orderBy('id')
            : $query->appOrder();
    }

    public function file(): HasOne
    {
        return $this->hasOne(File::class, 'id', 'file_id');
    }

    public function file2(): HasOne
    {
        return $this->hasOne(File::class, 'id', 'file2_id');
    }

    public function file3(): HasOne
    {
        return $this->hasOne(File::class, 'id', 'file3_id');
    }
}
