<?php

namespace App\Http\Controllers;

use App\Models\TimeLog;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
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

        $startDate = $filters['start_date'] ?? today()->toDateString();
        $endDate = $filters['end_date'] ?? today()->toDateString();
        $departmentSort = $filters['department_sort'] ?? null;

        $employees = DB::table('employees')
            ->where('role', 'employee')
            ->orderBy('name')
            ->get(['emp_id', 'name']);
        $departments = DB::table('departments')
            ->orderBy('department_name')
            ->get(['department_id', 'department_name']);

        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->startOfDay()->addDay();
        $now = now();
        $logsQuery = TimeLog::query()
            ->join('employees', 'employees.emp_id', '=', 'time_logs.emp_id')
            ->leftJoin('departments', 'departments.department_id', '=', 'employees.department_id')
            ->where('employees.role', 'employee')
            ->overlapping($start, $end)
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

        $entries = $logsQuery->get()
            ->flatMap(fn (TimeLog $log) => $log->dailyEntries($start, $end, $now));
        $sort = [['clock_in', 'desc']];
        if ($departmentSort !== null) {
            array_unshift($sort, ['department_name', $departmentSort], ['employee_name', 'asc']);
        }

        $page = LengthAwarePaginator::resolveCurrentPage();
        $attendanceLogs = new LengthAwarePaginator(
            $entries->sortBy($sort)->forPage($page, 25)->values(),
            $entries->count(),
            25,
            $page,
            ['path' => $request->url()],
        );
        $attendanceLogs->withQueryString();
        $attendanceLogs->getCollection()->each(fn (TimeLog $log) => $log->hours_worked = $log->workedHours($now));

        return view('admin.attendance.index', [
            'attendanceLogs' => $attendanceLogs,
            'employees' => $employees,
            'departments' => $departments,
            'selectedEmployee' => $filters['employee_id'] ?? '',
            'selectedDepartment' => $filters['department_id'] ?? '',
            'departmentSort' => $departmentSort,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'totalHours' => $entries->sum(fn (TimeLog $log) => $log->workedHours($now)),
            'totalEmployees' => $entries->pluck('emp_id')->unique()->count(),
        ]);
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

            DB::table('time_logs')->insert([
                'emp_id' => $employee->emp_id,
                'clock_in' => now(),
                'status' => 'pending',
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
