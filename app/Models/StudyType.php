<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Scout\Searchable;

class StudyType extends Model
{
    use HasFactory;
    use Searchable; // Buscador de estudios en agenda/worklist (Meili o database según SCOUT_DRIVER)

    protected $fillable = [
        'lab_area_id',
        'name',
        'is_interpretable',
        'active',
    ];

    protected $casts = [
        'is_interpretable' => 'boolean',
        'active' => 'boolean',
    ];

    public function labArea(): BelongsTo
    {
        return $this->belongsTo(LabArea::class);
    }

    public function prices(): HasMany
    {
        return $this->hasMany(PriceList::class);
    }

    public function feeRules(): HasMany
    {
        return $this->hasMany(FeeRule::class);
    }

    public function studies(): BelongsToMany
    {
        return $this->belongsToMany(Study::class, 'study_study_type');
    }

    public function studyCosts(): HasMany
    {
        return $this->hasMany(StudyCost::class);
    }

    /** Analitos que se reportan dentro de este estudio. */
    public function analytes(): HasMany
    {
        return $this->hasMany(Analyte::class);
    }

    public function interpretations(): HasMany
    {
        return $this->hasMany(Interpretation::class);
    }

    public function paymentCategories(): HasMany
    {
        return $this->hasMany(PaymentCategory::class);
    }

    /**
     * BOM de insumos del servicio (material necesario + cantidad).
     */
    public function materials(): BelongsToMany
    {
        return $this->belongsToMany(Material::class, 'study_type_materials')
            ->withPivot('quantity')
            ->withTimestamps();
    }

    /**
     * Documento buscable. Solo columnas reales de texto (el engine `database`
     * hace LIKE sobre cada clave — mismo criterio que Patient).
     */
    public function toSearchableArray(): array
    {
        return [
            'name' => $this->name,
        ];
    }

    /** Solo estudios activos en el índice. */
    public function shouldBeSearchable(): bool
    {
        return (bool) $this->active;
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('active', true);
    }

    public function scopeInterpretable(Builder $query): Builder
    {
        return $query->where('is_interpretable', true);
    }
}
