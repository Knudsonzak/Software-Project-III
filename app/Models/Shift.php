<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    protected $primaryKey = 'shift_id';

    protected $fillable = [
        'name',
        'effective_from',
        'effective_until',
    ];

    protected function casts(): array
    {
        return [
            'effective_from' => 'date',
            'effective_until' => 'date',
        ];
    }

    public function employees(): BelongsToMany
    {
        return $this->belongsToMany(Employee::class, 'employee_shifts', 'shift_id', 'emp_id', 'shift_id', 'emp_id')
            ->withPivot('employee_shift_id')
            ->withTimestamps();
    }

    public function days(): HasMany
    {
        return $this->hasMany(ShiftDay::class, 'shift_id', 'shift_id')
            ->orderBy('day_of_week');
    }
}
