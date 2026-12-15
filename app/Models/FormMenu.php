<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class FormMenu extends Model
{
    use HasFactory;

    public const CODE_HPP1 = 'HPP1';

    protected $fillable = [
        'code',
        'name',
        'category',
        'form_type_id',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'form_type_id' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function formType(): BelongsTo
    {
        return $this->belongsTo(FormType::class);
    }

    public function delegations(): HasMany
    {
        return $this->hasMany(FormDelegation::class);
    }

    /**
     * Synchronize the form_menus registry with all active FormType definitions plus FORM HPP 1.
     */
    public static function syncFromCatalog(): void
    {
        self::firstOrCreate(
            ['code' => self::CODE_HPP1],
            [
                'name' => 'FORM HPP 1 (Harga Pokok Penjualan 1)',
                'category' => 'Divisi Bisnis',
                'form_type_id' => null,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );

        $formTypes = FormType::orderBy('id')->get();
        foreach ($formTypes as $idx => $ft) {
            self::updateOrCreate(
                ['code' => $ft->code],
                [
                    'name' => $ft->name,
                    'category' => $ft->category ?? 'Umum',
                    'form_type_id' => $ft->id,
                    'is_active' => (bool) $ft->is_active,
                    'sort_order' => 10 + $idx,
                ]
            );
        }
    }

    /**
     * Retrieve all active form menus ordered by category & sort_order.
     *
     * @return Collection<int, FormMenu>
     */
    public static function getOrderedCatalog(): Collection
    {
        self::syncFromCatalog();

        return self::where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /**
     * Resolve or auto-register the FormMenu corresponding to a FormType.
     */
    public static function resolveForFormType(FormType $formType): self
    {
        return self::updateOrCreate(
            ['code' => $formType->code],
            [
                'name' => $formType->name,
                'category' => $formType->category ?? 'Umum',
                'form_type_id' => $formType->id,
                'is_active' => (bool) $formType->is_active,
            ]
        );
    }

    /**
     * Resolve or auto-register the FormMenu for FORM HPP 1.
     */
    public static function resolveForHpp1(): self
    {
        return self::firstOrCreate(
            ['code' => self::CODE_HPP1],
            [
                'name' => 'FORM HPP 1 (Harga Pokok Penjualan 1)',
                'category' => 'Divisi Bisnis',
                'form_type_id' => null,
                'is_active' => true,
                'sort_order' => 1,
            ]
        );
    }
}
