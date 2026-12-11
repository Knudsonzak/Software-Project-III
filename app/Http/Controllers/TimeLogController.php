<?php

namespace App\Http\Controllers;

use App\Models\Shift;
use App\Models\ShiftDay;
use App\Models\TimeLog;
use Carbon\Carbon;
use Carbon\WeekDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TimeLogController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $filters = $request->validate([
            'range' => ['nullable', Rule::in(['day', 'week', 'month', 'year'])],
            'reference_date' => ['nullable', 'date'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'employee_id' => [
                'nullable',
                'integer',
                Rule::exists('employees', 'emp_id')->where('role', 'employee'),
            ],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'department_id')],
            'department_sort' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $hasPeriodParameters = isset($filters['range']) || isset($filters['reference_date']);
        $hasCustomDateRange = ! $hasPeriodParameters
            && (isset($filters['start_date']) || isset($filters['end_date']));

        if ($hasCustomDateRange) {
            $range = 'custom';
            $startDate = $filters['start_date'] ?? today()->toDateString();
            $endDate = $filters['end_date'] ?? today()->toDateString();
            $periodStart = Carbon::parse($startDate)->startOfDay();
            $periodEnd = Carbon::parse($endDate)->endOfDay();
            $referenceDate = $periodStart->copy();
            $prevDate = $referenceDate->copy()->subDay()->toDateString();
            $nextDate = $referenceDate->copy()->addDay()->toDateString();
            $rangeLabel = $this->dateRangeLabel($periodStart, $periodEnd);
        } else {
            $range = $filters['range'] ?? 'day';
            $referenceDate = Carbon::parse($filters['reference_date'] ?? today())->startOfDay();

            switch ($range) {
                case 'week':
                    $periodStart = $referenceDate->copy()->startOfWeek(WeekDay::Monday);
                    $periodEnd = $referenceDate->copy()->endOfWeek(WeekDay::Sunday);
                    break;
                case 'month':
                    $periodStart = $referenceDate->copy()->startOfMonth();
                    $periodEnd = $referenceDate->copy()->endOfMonth();
                    break;
                case 'year':
                    $periodStart = $referenceDate->copy()->startOfYear();
                    $periodEnd = $referenceDate->copy()->endOfYear();
                    break;
                default:
                    $periodStart = $referenceDate->copy()->startOfDay();
                    $periodEnd = $referenceDate->copy()->endOfDay();
                    break;
            }

            $startDate = $periodStart->toDateString();
            $endDate = $periodEnd->toDateString();
            $referenceDate = $periodStart->copy();
            $prevDate = match ($range) {
                'week' => $periodStart->copy()->subWeek()->toDateString(),
                'month' => $periodStart->copy()->subMonth()->toDateString(),
                'year' => $periodStart->copy()->subYear()->toDateString(),
                default => $periodStart->copy()->subDay()->toDateString(),
            };
            $nextDate = match ($range) {
                'week' => $periodStart->copy()->addWeek()->toDateString(),
                'month' => $periodStart->copy()->addMonth()->toDateString(),
                'year' => $periodStart->copy()->addYear()->toDateString(),
                default => $periodStart->copy()->addDay()->toDateString(),
            };
            $rangeLabel = match ($range) {
                'week' => $this->dateRangeLabel($periodStart, $periodEnd),
                'month' => $periodStart->format('F Y'),
                'year' => $periodStart->format('Y'),
                default => $periodStart->format('F j, Y'),
            };
        }

        $departmentSort = $filters['department_sort'] ?? null;

        $employees = DB::table('employees')
            ->where('role', 'employee')
            ->orderBy('name')
            ->get(['emp_id', 'name']);
        $departments = DB::table('departments')
            ->orderBy('department_name')
            ->get(['department_id', 'department_name']);

        $logsQuery = DB::table('time_logs')
            ->join('employees', 'employees.emp_id', '=', 'time_logs.emp_id')
            ->leftJoin('departments', 'departments.department_id', '=', 'employees.department_id')
            ->where('employees.role', 'employee')
            ->where('time_logs.clock_in', '>=', $periodStart)
            ->where('time_logs.clock_in', '<=', $periodEnd)
            ->select([
                'time_logs.*',
                'employees.name as employee_name',
                'employees.email as employee_email',
                DB::raw("COALESCE(NULLIF(departments.department_name, ''), 'Unassigned') as department_name"),
            ]);

        if (! empty($filters['employee_id'])) {
            $logsQuery->where('time_logs.emp_id', $filters['employee_id']);
        }

        if (! empty($filters['department_id'])) {
            $logsQuery->where('employees.department_id', $filters['department_id']);
        }

        $matchingLogs = clone $logsQuery;
        $totalHours = (float) (clone $logsQuery)->sum('time_logs.hours');
        $totalEmployees = (clone $logsQuery)
            ->distinct()
            ->count('time_logs.emp_id');

        $unrecordedLogs = (clone $logsQuery)
            ->whereNull('time_logs.hours')
            ->get(['time_logs.clock_in', 'time_logs.clock_out', 'time_logs.break_minutes']);

        foreach ($unrecordedLogs as $log) {
            $clockIn = Carbon::parse($log->clock_in);
            $clockOut = $log->clock_out ? Carbon::parse($log->clock_out) : now();
            $elapsedSeconds = max(0, $clockOut->getTimestamp() - $clockIn->getTimestamp());
            $totalHours += max(0, $elapsedSeconds - ((int) $log->break_minutes * 60)) / 3600;
        }

        if ($departmentSort !== null) {
            $matchingLogs
                ->orderByRaw("COALESCE(NULLIF(departments.department_name, ''), 'Unassigned') {$departmentSort}")
                ->orderBy('employees.name')
                ->orderByDesc('time_logs.clock_in');
        } else {
            $matchingLogs->orderByDesc('time_logs.clock_in');
        }

        $attendanceLogs = $matchingLogs->paginate(25)->withQueryString();

        $attendanceLogs->getCollection()->transform(function ($log): object {
            if ($log->hours !== null) {
                $log->hours_worked = (float) $log->hours;

                return $log;
            }

            $clockIn = Carbon::parse($log->clock_in);
            $clockOut = $log->clock_out ? Carbon::parse($log->clock_out) : now();
            $elapsedSeconds = max(0, $clockOut->getTimestamp() - $clockIn->getTimestamp());
            $log->hours_worked = max(0, $elapsedSeconds - ((int) $log->break_minutes * 60)) / 3600;

            return $log;
        });

        return view('admin.attendance.index', [
            'attendanceLogs' => $attendanceLogs,
            'employees' => $employees,
            'departments' => $departments,
            'selectedEmployee' => $filters['employee_id'] ?? '',
            'selectedDepartment' => $filters['department_id'] ?? '',
            'departmentSort' => $departmentSort,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'range' => $range,
            'navigationRange' => $range === 'custom' ? 'day' : $range,
            'referenceDate' => $referenceDate->toDateString(),
            'prevDate' => $prevDate,
            'nextDate' => $nextDate,
            'todayDate' => today()->toDateString(),
            'rangeLabel' => $rangeLabel,
            'totalHours' => $totalHours,
            'totalEmployees' => $totalEmployees,
        ]);
    }

    private function dateRangeLabel(Carbon $start, Carbon $end): string
    {
        if ($start->isSameDay($end)) {
            return $start->format('F j, Y');
        }

        if ($start->format('Y') !== $end->format('Y')) {
            return $start->format('M j, Y').' – '.$end->format('M j, Y');
        }

        return $start->format('M j').' – '.$end->format('M j, Y');
    }

    public function approve(Request $request, TimeLog $timeLog): RedirectResponse
    {
        return $this->updateTimeLogStatus(
            $request,
            $timeLog,
            ['pending'],
            'approved',
            'Time sheet approved.',
            'Only completed pending time sheets can be approved.'
        );
    }

    public function reject(Request $request, TimeLog $timeLog): RedirectResponse
    {
        return $this->updateTimeLogStatus(
            $request,
            $timeLog,
            ['pending'],
            'rejected',
            'Time sheet rejected.',
            'Only completed pending time sheets can be rejected.'
        );
    }

    public function returnToPending(Request $request, TimeLog $timeLog): RedirectResponse
    {
        return $this->updateTimeLogStatus(
            $request,
            $timeLog,
            ['approved', 'rejected'],
            'pending',
            'Time sheet returned to pending.',
            'Only completed approved or rejected time sheets can be returned to pending.'
        );
    }

    private function updateTimeLogStatus(
        Request $request,
        TimeLog $timeLog,
        array $allowedStatuses,
        string $status,
        string $successMessage,
        string $errorMessage
    ): RedirectResponse {
        abort_unless($request->user()?->role === 'admin', 403);

        $updated = DB::table('time_logs')
            ->where('id', $timeLog->id)
            ->whereIn('status', $allowedStatuses)
            ->whereNotNull('clock_out')
            ->update([
                'status' => $status,
                'updated_at' => now(),
            ]);

        $redirect = redirect()->route('admin.attendance.index', $request->query());

        if (! $updated) {
            return $redirect->with('error', $errorMessage);
        }

        return $redirect->with('success', $successMessage);
    }

    public function clockIn(): RedirectResponse
    {
        $employee = Auth::user();
        abort_unless($employee->role === 'employee', 403);

        $alreadyClockedIn = DB::transaction(function () use ($employee): bool {
            DB::table('employees')
                ->where('emp_id', $employee->emp_id)
                ->lockForUpdate()
                ->first();

            $openLog = DB::table('time_logs')
                ->where('emp_id', $employee->emp_id)
                ->whereNull('clock_out')
                ->exists();

            if ($openLog) {
                return true;
            }

            $clockIn = now();
            $attendance = $this->attendanceForClockIn($employee->emp_id, $clockIn);

            DB::table('time_logs')->insert([
                'emp_id' => $employee->emp_id,
                'clock_in' => $clockIn,
                'status' => 'pending',
                'attendance_status' => $attendance['status'],
                'minutes_late' => $attendance['minutes_late'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return false;
        });

        if ($alreadyClockedIn) {
            return back()->with('error', 'You are already clocked in.');
        }

        return redirect()->route('dashboard')->with('success', 'You are clocked in.');
    }

    private function attendanceForClockIn(int $employeeId, Carbon $clockIn): array
    {
        $workDate = $clockIn->toDateString();
        $previousWorkDate = $clockIn->copy()->subDay();
        $shifts = Shift::query()
            ->with('days')
            ->whereHas('employees', fn ($query) => $query->where('employees.emp_id', $employeeId))
            ->where(function ($query) use ($workDate): void {
                $query->whereNull('effective_from')
                    ->orWhereDate('effective_from', '<=', $workDate);
            })
            ->where(function ($query) use ($previousWorkDate): void {
                $query->whereNull('effective_until')
                    ->orWhereDate('effective_until', '>=', $previousWorkDate->toDateString());
            })
            ->get();

        $hasScheduleToday = false;
        $todayCandidates = [];
        $ongoingOvernightCandidates = [];

        foreach ($shifts as $shift) {
            $activeToday = $this->scheduleIsActiveOn($shift, $workDate);
            if ($activeToday) {
                $hasScheduleToday = true;
                $shiftDay = $shift->days->firstWhere('day_of_week', $clockIn->dayOfWeekIso);
                if ($shiftDay !== null) {
                    $todayCandidates[] = $this->shiftCandidate($workDate, $shiftDay);
                }
            }

            if (! $this->scheduleIsActiveOn($shift, $previousWorkDate->toDateString())) {
                continue;
            }

            $previousDay = $shift->days->firstWhere('day_of_week', $previousWorkDate->dayOfWeekIso);
            if ($previousDay === null) {
                continue;
            }

            $candidate = $this->shiftCandidate($previousWorkDate->toDateString(), $previousDay);
            if ($candidate['ends_at']->gt($candidate['starts_at'])
                && $candidate['ends_at']->toDateString() !== $candidate['starts_at']->toDateString()
                && $clockIn->betweenIncluded($candidate['starts_at'], $candidate['ends_at'])) {
                $ongoingOvernightCandidates[] = $candidate;
            }
        }

        $candidates = $ongoingOvernightCandidates !== [] ? $ongoingOvernightCandidates : $todayCandidates;
        if ($candidates === []) {
            return [
                'status' => $hasScheduleToday ? 'wrong_day' : 'unscheduled',
                'minutes_late' => 0,
            ];
        }

        usort($candidates, fn (array $left, array $right): int => abs($clockIn->getTimestamp() - $left['starts_at']->getTimestamp())
            <=> abs($clockIn->getTimestamp() - $right['starts_at']->getTimestamp()));
        $expectedStart = $candidates[0]['starts_at'];

        if ($clockIn->gt($expectedStart->copy()->addMinutes(5))) {
            return [
                'status' => 'late',
                'minutes_late' => (int) ceil(($clockIn->getTimestamp() - $expectedStart->getTimestamp()) / 60),
            ];
        }

        return [
            'status' => 'on_time',
            'minutes_late' => 0,
        ];
    }

    private function scheduleIsActiveOn(Shift $shift, string $workDate): bool
    {
        return ($shift->effective_from === null || $shift->effective_from->toDateString() <= $workDate)
            && ($shift->effective_until === null || $shift->effective_until->toDateString() >= $workDate);
    }

    private function shiftCandidate(string $workDate, ShiftDay $shiftDay): array
    {
        $startsAt = Carbon::parse($workDate.' '.$shiftDay->expected_start);
        $endsAt = Carbon::parse($workDate.' '.$shiftDay->expected_end);

        if ($endsAt->lte($startsAt)) {
            $endsAt->addDay();
        }

        return [
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ];
    }

    public function clockOut(): RedirectResponse
    {
        $employee = Auth::user();
        abort_unless($employee->role === 'employee', 403);

        $clockedOut = DB::transaction(function () use ($employee): bool {
            DB::table('employees')
                ->where('emp_id', $employee->emp_id)
                ->lockForUpdate()
                ->first();

            $openLog = DB::table('time_logs')
                ->whereNull('clock_out')
                ->where('emp_id', $employee->emp_id)
                ->orderByDesc('clock_in')
                ->lockForUpdate()
                ->first();

            if (! $openLog) {
                return false;
            }

            $clockOut = now();
            $clockIn = Carbon::parse($openLog->clock_in);
            $elapsedSeconds = max(0, $clockOut->getTimestamp() - $clockIn->getTimestamp());
            $workedSeconds = max(0, $elapsedSeconds - ((int) $openLog->break_minutes * 60));

            DB::table('time_logs')
                ->where('id', $openLog->id)
                ->where('emp_id', $employee->emp_id)
                ->whereNull('clock_out')
                ->update([
                    'clock_out' => $clockOut,
                    'hours' => round($workedSeconds / 3600, 2),
                    'updated_at' => now(),
                ]);

            return true;
        });

        if (! $clockedOut) {
            return back()->with('error', 'You are not currently clocked in.');
        }

        return redirect()->route('dashboard')->with('success', 'You are clocked out.');
    }
}
