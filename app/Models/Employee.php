<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\HasApiTokens;

class Employee extends Authenticatable
{
    use HasApiTokens, HasFactory;

    protected $primaryKey = 'emp_id';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'role',
        'password',
        'salary',
        'profile_picture',
        'department_id',
        'designation_id',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'department_id');
    }

    public function designation(): BelongsTo
    {
        return $this->belongsTo(Designation::class, 'designation_id', 'designation_id');
    }

    public function timeLogs(): HasMany
    {
        return $this->hasMany(TimeLog::class, 'emp_id', 'emp_id');
    }

    public function shifts(): BelongsToMany
    {
        return $this->belongsToMany(Shift::class, 'employee_shifts', 'emp_id', 'shift_id', 'emp_id', 'shift_id')
            ->withPivot('employee_shift_id')
            ->withTimestamps();
    }
  
    public function profilePictureUrl(): string
    {
        return $this->profile_picture
            ? Storage::disk('public')->url($this->profile_picture)
            : asset('images/default-avatar.svg');
    }
}
