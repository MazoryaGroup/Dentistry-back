<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Staff extends Model
{
    protected $table = 'staff';

    /*
    |--------------------------------------------------------------------------
    | Fillable
    |--------------------------------------------------------------------------
    */

    protected $fillable = [

        // Basic information
        'name',
        'name_en',
        'role',
        'slug',
        'phone',
        'email',
        'avatar',
        'is_active',

        // Doctor specialty
        'specialty_fa',
        'specialty_en',

        // Academic degree
        'degree_fa',
        'degree_en',

        // Biography
        'bio_fa',
        'bio_en',

        // Education
        'education_fa',
        'education_en',

        // Professional experience
        'experience_fa',
        'experience_en',
        'experience_years',

        // Medical license
        'medical_license_number',

        // Certifications
        'certifications_fa',
        'certifications_en',
    ];

    /*
    |--------------------------------------------------------------------------
    | Default Values
    |--------------------------------------------------------------------------
    */

    protected $attributes = [
        'role' => 'staff',
        'is_active' => true,
    ];

    /*
    |--------------------------------------------------------------------------
    | Casts
    |--------------------------------------------------------------------------
    */

    protected $casts = [
        'is_active' => 'boolean',
        'experience_years' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Role Helpers
    |--------------------------------------------------------------------------
    */

    public function isDoctor(): bool
    {
        return $this->role === 'doctor';
    }

    public function isStaff(): bool
    {
        return $this->role === 'staff';
    }

    /*
    |--------------------------------------------------------------------------
    | Query Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeDoctors(Builder $query): Builder
    {
        return $query->where('role', 'doctor');
    }

    public function scopePersonnel(Builder $query): Builder
    {
        return $query->where('role', 'staff');
    }

    /*
    |--------------------------------------------------------------------------
    | Service Relations
    |--------------------------------------------------------------------------
    */

    public function staffServices(): HasMany
    {
        return $this->hasMany(StaffService::class);
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(
            Service::class,
            'staff_services'
        )
            ->withPivot([
                'duration',
                'price',
                'is_active',
            ])
            ->withTimestamps();
    }

    /*
    |--------------------------------------------------------------------------
    | Work Schedule
    |--------------------------------------------------------------------------
    */

    public function schedules(): HasMany
    {
        return $this->hasMany(StaffSchedule::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Staff Breaks
    |--------------------------------------------------------------------------
    */

    public function breaks(): HasMany
    {
        return $this->hasMany(StaffBreak::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Staff Leaves
    |--------------------------------------------------------------------------
    */

    public function leaves(): HasMany
    {
        return $this->hasMany(StaffLeave::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Booking Relations
    |--------------------------------------------------------------------------
    */

    public function bookingServices(): HasMany
    {
        return $this->hasMany(BookingService::class);
    }

    public function bookingHolds(): HasMany
    {
        return $this->hasMany(BookingHold::class);
    }
}
