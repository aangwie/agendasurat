<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KodeWilayah extends Model
{
    /**
     * Nama tabel mengikuti lampiran Perbup Pacitan 87/2016.
     */
    protected $table = 'kode_wilayah';

    /**
     * @var array<int, string>
     */
    public const LEVEL_LABELS = [
        1 => 'Kabupaten',
        2 => 'Kelompok',
        3 => 'Unit',
        4 => 'Sub Unit',
        5 => 'Rincian',
    ];

    /**
     * @var array<int, string>
     */
    public const LEVEL_SHORT_LABELS = [
        1 => 'Kabupaten',
        2 => 'Kelompok',
        3 => 'Unit',
        4 => 'Sub',
        5 => 'Rincian',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'code',
        'name',
        'parent_id',
        'level',
        'sort_order',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Get the parent kode wilayah.
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * Get the child kode wilayah.
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * Order the rows in the same order as the Perbup attachment.
     */
    public function scopeInDocumentOrder(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('code');
    }

    /**
     * Get a human readable label for the hierarchy level.
     */
    public function levelLabel(): string
    {
        return self::LEVEL_LABELS[$this->level] ?? 'Kode Wilayah';
    }
}
