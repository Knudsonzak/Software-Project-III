<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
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
        'attendance_status',
        'minutes_late',
    ];

    protected function casts(): array
    {
        return [
            'clock_in' => 'datetime',
            'clock_out' => 'datetime',
            'hours' => 'decimal:2',
            'minutes_late' => 'integer',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'emp_id', 'emp_id');
    }

    public function scopeOverlapping(Builder $query, CarbonInterface $start, CarbonInterface $end): Builder
    {
        return $query->where('time_logs.clock_in', '<', $end)
            ->where(fn (Builder $query) => $query->where('time_logs.clock_in', '>=', $start)
                ->orWhere('time_logs.clock_out', '>', $start)
                ->orWhereNull('time_logs.clock_out'));
    }

    public function dailyEntries(CarbonInterface $start, CarbonInterface $end, ?CarbonInterface $asOf = null): array
    {
        $clockIn = $this->clock_in;
        $clockOut = $this->clock_out ?? $asOf;

        if ($clockOut === null || $clockOut->lte($clockIn)) {
            return $clockIn->gte($start) && $clockIn->lt($end) ? [$this] : [];
        }

        $elapsed = $clockOut->getTimestamp() - $clockIn->getTimestamp();
        $breakMinutes = (int) $this->break_minutes;
        $hours = round($this->workedHours($clockOut), 2);
        $entries = [];
        $segmentStart = $clockIn->max($start);
        $rangeEnd = $clockOut->min($end);

        while ($segmentStart->lt($rangeEnd)) {
            $segmentEnd = $segmentStart->copy()->startOfDay()->addDay()->min($rangeEnd);
            $startShare = ($segmentStart->getTimestamp() - $clockIn->getTimestamp()) / $elapsed;
            $endShare = ($segmentEnd->getTimestamp() - $clockIn->getTimestamp()) / $elapsed;

            // Round cumulative amounts so the daily portions add back up to the shift totals.
            $entry = clone $this;
            $entry->clock_in = $segmentStart;
            $entry->clock_out = $this->clock_out === null && $segmentEnd->eq($clockOut) ? null : $segmentEnd;
            $entry->break_minutes = round($breakMinutes * $endShare) - round($breakMinutes * $startShare);
            $entry->hours = round(round($hours * $endShare, 2) - round($hours * $startShare, 2), 2);
            $entries[] = $entry;
            $segmentStart = $segmentEnd;
        }

        return $entries;
    }

    public static function dailyHoursFor(int $employeeId, CarbonInterface $start, CarbonInterface $end): Collection
    {
        $timezone = config('app.display_timezone', 'America/New_York');
        $localStart = Carbon::createFromFormat('Y-m-d H:i:s', $start->toDateString().' 00:00:00', $timezone);
        $localEnd = Carbon::createFromFormat('Y-m-d H:i:s', $end->toDateString().' 00:00:00', $timezone);
        $utcStart = $localStart->copy()->utc();
        $utcEnd = $localEnd->copy()->utc();

        $logs = static::query()
            ->where('emp_id', $employeeId)
            ->whereNotNull('clock_out')
            ->where('status', '!=', 'rejected')
            ->where('clock_in', '<', $utcEnd)
            ->where('clock_out', '>', $utcStart)
            ->get();

        $hoursByDate = [];

        foreach ($logs as $log) {
            $localLog = clone $log;
            $localLog->clock_in = $log->clock_in->copy()->setTimezone($timezone);
            $localLog->clock_out = $log->clock_out->copy()->setTimezone($timezone);

            foreach ($localLog->dailyEntries($localStart, $localEnd) as $entry) {
                $date = $entry->clock_in->toDateString();
                $hoursByDate[$date] = ($hoursByDate[$date] ?? 0) + $entry->completedHours();
            }
        }

        return collect($hoursByDate)
            ->map(fn (float $hours) => round($hours, 2));
    }

    public static function weeklyHoursFor(int $employeeId, CarbonInterface $start, CarbonInterface $end): Collection
    {
        return static::dailyHoursFor($employeeId, $start, $end)
            ->groupBy(fn ($hours, $date) => Carbon::parse($date)->startOfWeek(Carbon::MONDAY)->toDateString())
            ->map(fn (Collection $days) => $days->sum());
    }

    public function completedHours(): float
    {
        return round($this->workedHours($this->clock_out), 2);
    }

    public function workedHours(CarbonInterface $asOf): float
    {
        if ($this->hours !== null) {
            return (float) $this->hours;
        }

        $seconds = ($this->clock_out ?? $asOf)->getTimestamp() - $this->clock_in->getTimestamp();

        return max(0, $seconds - $this->break_minutes * 60) / 3600;
    }
}
