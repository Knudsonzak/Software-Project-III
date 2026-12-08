<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class TimeLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'emp_id',
        'clock_in',
        'clock_out',
        'break_minutes',
        'hours',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'clock_in' => 'datetime',
            'clock_out' => 'datetime',
            'hours' => 'decimal:2',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'emp_id', 'emp_id');
    }

    public static function dailyHoursFor(int $employeeId, CarbonInterface $start, CarbonInterface $end): Collection
    {
        return static::query()
            ->where('emp_id', $employeeId)
            ->whereNotNull('clock_out')
            ->where('status', '!=', 'rejected')
            ->where('clock_in', '>=', $start)
            ->where('clock_in', '<', $end)
            ->get()
            ->groupBy(fn (TimeLog $log) => $log->clock_in->toDateString())
            ->map(fn (Collection $logs) => $logs->sum(fn (TimeLog $log) => $log->completedHours()));
    }

    public static function weeklyHoursFor(int $employeeId, CarbonInterface $start, CarbonInterface $end): Collection
    {
        return static::dailyHoursFor($employeeId, $start, $end)
            ->groupBy(fn ($hours, $date) => Carbon::parse($date)->startOfWeek(Carbon::MONDAY)->toDateString())
            ->map(fn (Collection $days) => $days->sum());
    }

    public function completedHours(): float
    {
        if ($this->hours !== null) {
            return (float) $this->hours;
        }

        $seconds = $this->clock_out->getTimestamp() - $this->clock_in->getTimestamp();

        return round(max(0, $seconds - $this->break_minutes * 60) / 3600, 2);
    }
}
