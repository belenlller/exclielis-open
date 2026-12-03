<?php

namespace App\Models;

use App\Enums\StudyStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Study extends Model
{
    use HasFactory;

    protected $fillable = [
        'patient_id',
        'branch_id',
        'payer_id',
        'doctor_id',
        'technician_id',
        'radiologist_id',
        'study_date',
        'scheduled_end',
        'status',
        'placeholder_reason',
        'notes',
        'delivered_to',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'study_date' => 'datetime',
            'scheduled_end' => 'datetime',
            'delivered_at' => 'datetime',
            'status' => StudyStatus::class,
        ];
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(Payer::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function radiologist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'radiologist_id');
    }

    public function studyTypes(): BelongsToMany
    {
        return $this->belongsToMany(StudyType::class, 'study_study_type');
    }

    public function costs(): HasMany
    {
        return $this->hasMany(StudyCost::class);
    }

    public function interpretations(): HasMany
    {
        return $this->hasMany(Interpretation::class);
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class);
    }

    public function payments(): BelongsToMany
    {
        return $this->belongsToMany(Payment::class, 'payment_study');
    }

    public function resultTokens(): HasMany
    {
        return $this->hasMany(ResultToken::class);
    }

    public function consentForms(): HasMany
    {
        return $this->hasMany(ConsentForm::class);
    }

    public function diagnoses(): HasMany
    {
        return $this->hasMany(StudyDiagnosis::class);
    }

    public function clinicalNotes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class);
    }

    public function materialConsumptions(): HasMany
    {
        return $this->hasMany(StudyMaterialConsumption::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    // Dynamic Financial Accessors (Eliminating Legacy Dead Cache Flags)
    
    public function totalPrice(): float
    {
        return (float) $this->costs->sum('price');
    }

    public function totalPaid(): float
    {
        return (float) $this->payments->sum('total');
    }

    public function isPaid(): bool
    {
        // Source of truth: existence of a completed payment relation
        return $this->payments->isNotEmpty();
    }

    public function scopeStatus(Builder $query, StudyStatus $status): Builder
    {
        return $query->where('status', $status->value);
    }
}
