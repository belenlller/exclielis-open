<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Laravel\Scout\Searchable;

class Patient extends Model
{
    use HasFactory;
    use Searchable; // Búsqueda vía Scout (Meilisearch en prod, database como fallback)

    // Exponer accesores derivados en la serialización a Inertia/JSON.
    protected $appends = ['full_name', 'age'];

    protected $fillable = [
        'first_name',
        'paternal_last_name',
        'maternal_last_name',
        'gender',
        'birth_date',
        'state',
        'municipality',
        'address',
        'phone_primary',
        'phone_secondary',
        'occupation',
        'civil_status',
        'email',
        'referred_by',
        'medical_history',
    ];

    protected $casts = [
        'birth_date' => 'date',
        'medical_history' => 'array', // Auto JSON cast
    ];

    public function studies(): HasMany
    {
        return $this->hasMany(Study::class);
    }

    public function allergies(): HasMany
    {
        return $this->hasMany(PatientAllergy::class);
    }

    public function antecedents(): HasMany
    {
        return $this->hasMany(PatientAntecedent::class);
    }

    public function clinicalNotes(): HasMany
    {
        return $this->hasMany(ClinicalNote::class);
    }

    public function clinicalFiles(): HasMany
    {
        return $this->hasMany(ClinicalFile::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn () => trim("{$this->first_name} {$this->paternal_last_name} {$this->maternal_last_name}")
        );
    }

    /** Edad en años cumplidos, derivada de birth_date (null si no hay fecha). */
    protected function age(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->birth_date ? $this->birth_date->age : null
        );
    }

    /**
     * Código de sexo del paciente traducido al vocabulario de los rangos de
     * referencia (`ReferenceRange.sex` = 'M'/'F'/'any'). `gender` es un campo
     * heterogéneo en el clon —conviven 'M'/'F'/'O' con 'Masculino'/'Femenino'/
     * 'Otro'— así que se normaliza por la inicial: 'm*' → 'M', 'f*' → 'F', cualquier
     * otra cosa (Otro, vacío, null) → 'any' (rango neutro, nunca se fabrica sexo).
     *
     * Es la fuente de verdad de la traducción sexo→rango: la captura de resultados
     * la usa para el snapshot `Result.sex`, sin duplicar el mapa en el controlador.
     */
    public function sexCode(): string
    {
        $initial = strtoupper(substr(trim((string) $this->gender), 0, 1));

        return match ($initial) {
            'M' => 'M',
            'F' => 'F',
            default => 'any',
        };
    }

    /**
     * Edad en días a una fecha dada (por defecto, ahora). Es el insumo que consume
     * la resolución de rangos por banda de edad (`age_min_days`/`age_max_days`) y el
     * snapshot `Result.age_days` al momento de la captura —guardar la edad AL MEDIR
     * hace la bandera histórica reproducible aunque el paciente se corrija después.
     * `null` si no hay `birth_date` (edad desconocida → bandera desconocida, honesto).
     */
    public function ageInDaysAt(?DateTimeInterface $at = null): ?int
    {
        if ($this->birth_date === null) {
            return null;
        }

        $at = $at !== null ? Carbon::instance(Carbon::parse($at)) : Carbon::now();

        // diffInDays es no-negativo por defecto; un $at anterior al nacimiento (dato
        // corrupto) daría un valor positivo espurio, así que se acota a >= 0 explícito.
        return (int) max(0, $this->birth_date->diffInDays($at, false));
    }

    /**
     * Documento que se indexa en el motor de búsqueda. Sólo campos buscables
     * (texto): el resto (edad, conteo de estudios) se calcula al hidratar el modelo.
     */
    public function toSearchableArray(): array
    {
        // Sólo columnas REALES y de texto: el engine `database` (fallback de prod)
        // hace LIKE sobre cada clave, así que no puede incluir accesores como
        // full_name. Meilisearch matchea igual a través de los campos de nombre.
        return [
            'first_name' => $this->first_name,
            'paternal_last_name' => $this->paternal_last_name,
            'maternal_last_name' => $this->maternal_last_name,
            'email' => $this->email,
            'phone_primary' => $this->phone_primary,
            'phone_secondary' => $this->phone_secondary,
        ];
    }
}
