<?php

namespace App\Http\Controllers;

use App\Models\Payroll;
use App\Models\Shift;
use App\Models\TimeLog;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class EmployeePortalController extends Controller
{
    public function timesheet(Request $request): View
    {
        abort_unless($request->user()->role === 'employee', 403);

        $filters = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $month = isset($filters['month'])
            ? Carbon::createFromFormat('!Y-m', $filters['month'])
            : now()->startOfMonth();
        $calendarStart = $month->copy()->startOfWeek(Carbon::MONDAY);
        $calendarEnd = $month->copy()->endOfMonth()->startOfWeek(Carbon::MONDAY)->addWeek();
        $employeeId = $request->user()->emp_id;
        $monthEnd = $month->copy()->addMonth();

        $logs = TimeLog::query()
            ->where('emp_id', $employeeId)
            ->where('clock_in', '>=', $month)
            ->where('clock_in', '<', $monthEnd)
            ->orderByDesc('clock_in')
            ->get();

        $shiftSchedules = Shift::query()
            ->with('days')
            ->whereHas('employees', fn ($query) => $query->where('employees.emp_id', $employeeId))
            ->where(fn ($query) => $query->whereNull('effective_until')
                ->orWhereDate('effective_until', '>=', $calendarStart->toDateString()))
            ->where(fn ($query) => $query->whereNull('effective_from')
                ->orWhereDate('effective_from', '<', $calendarEnd->toDateString()))
            ->get();
        $scheduledShifts = collect();
        for ($workDate = $calendarStart->copy(); $workDate->lt($calendarEnd); $workDate->addDay()) {
            $dateShifts = collect();

            foreach ($shiftSchedules as $shift) {
                if ($shift->effective_from !== null && $workDate->lt($shift->effective_from->copy()->startOfDay())) {
                    continue;
                }

                if ($shift->effective_until !== null && $workDate->gt($shift->effective_until->copy()->startOfDay())) {
                    continue;
                }

                $shiftDay = $shift->days->firstWhere('day_of_week', $workDate->dayOfWeekIso);
                if ($shiftDay === null) {
                    continue;
                }

                $start = Carbon::parse($shiftDay->expected_start);
                $end = Carbon::parse($shiftDay->expected_end);
                $dateShifts->push((object) [
                    'name' => $shift->name,
                    'expected_start' => $start,
                    'expected_end' => $end,
                    'ends_next_day' => $end->format('H:i') < $start->format('H:i'),
                ]);
            }

            if ($dateShifts->isNotEmpty()) {
                $scheduledShifts->put($workDate->toDateString(), $dateShifts);
            }
        }

        return view('employee-timesheet', [
            'month' => $month,
            'calendarStart' => $calendarStart,
            'calendarEnd' => $calendarEnd,
            'logs' => $logs,
            'dailyHours' => TimeLog::dailyHoursFor($employeeId, $calendarStart, $calendarEnd),
            'weeklyHours' => TimeLog::weeklyHoursFor($employeeId, $calendarStart, $calendarEnd),
            'scheduledShifts' => $scheduledShifts,
        ]);
    }

    public function index(Request $request): View
    {
        abort_unless($request->user()->role === 'employee', 403);

        $employeeId = $request->user()->emp_id;
        $now = now();
        $monthStart = $now->copy()->startOfMonth();
        $weekStart = $now->copy()->startOfDay()->subDays(6);
        $start = $monthStart->min($weekStart);
        $end = $now->copy()->startOfDay()->addDay();
        $logs = TimeLog::query()
            ->where('emp_id', $employeeId)
            ->overlapping($start, $end)
            ->where('clock_in', '<=', $now)
            ->get()
            ->flatMap(fn (TimeLog $log) => $log->dailyEntries($start, $end, $now));

        $monthHours = $logs
            ->filter(fn (TimeLog $log) => $log->clock_in->gte($monthStart))
            ->sum(fn (TimeLog $log) => $log->workedHours($now));

        $weekly = collect(range(6, 0))->map(function ($daysAgo) use ($logs, $now) {
            $date = $now->copy()->subDays($daysAgo);

            return [
                'label' => $date->format('D'),
                'date' => $date->format('M j'),
                'hours' => round($logs->filter(fn (TimeLog $log) => $log->clock_in->isSameDay($date))
                    ->sum(fn (TimeLog $log) => $log->workedHours($now)), 1),
            ];
        });

        $payroll = DB::table('payrolls')
            ->where('emp_id', $employeeId)
            ->orderByDesc('created_at')
            ->orderByDesc('payroll_id')
            ->limit(6)
            ->get();
        $leaves = DB::table('leave_forms')
            ->join('leave_types', 'leave_forms.leave_type_id', '=', 'leave_types.leave_type_id')
            ->where('leave_forms.emp_id', $employeeId)
            ->select('leave_forms.*', 'leave_types.name as leave_type')
            ->orderByDesc('leave_forms.created_at')
            ->orderByDesc('leave_forms.form_id')
            ->limit(5)
            ->get();
        $activeLog = TimeLog::query()
            ->where('emp_id', $employeeId)
            ->whereNull('clock_out')
            ->orderByDesc('clock_in')
            ->first();
        $shiftSchedules = Shift::query()
            ->with('days')
            ->whereHas('employees', fn ($query) => $query->where('employees.emp_id', $employeeId))
            ->get();
        $upcomingShifts = collect();

        for ($daysAhead = 0; $daysAhead < 31 && $upcomingShifts->count() < 7; $daysAhead++) {
            $workDate = $now->copy()->startOfDay()->addDays($daysAhead);

            foreach ($shiftSchedules as $shift) {
                if ($shift->effective_from !== null && $workDate->lt($shift->effective_from->copy()->startOfDay())) {
                    continue;
                }

                if ($shift->effective_until !== null && $workDate->gt($shift->effective_until->copy()->startOfDay())) {
                    continue;
                }

                $shiftDay = $shift->days->firstWhere('day_of_week', $workDate->dayOfWeekIso);

                if ($shiftDay === null) {
                    continue;
                }

                $start = Carbon::parse($shiftDay->expected_start);
                $end = Carbon::parse($shiftDay->expected_end);

                $upcomingShifts->push((object) [
                    'name' => $shift->name,
                    'work_date' => $workDate->copy(),
                    'expected_start' => $start,
                    'expected_end' => $end,
                    'ends_next_day' => $end->format('H:i') < $start->format('H:i'),
                ]);
            }
        }

        return view('employee-dashboard', [
            'monthHours' => $monthHours,
            'weekly' => $weekly,
            'payroll' => $payroll,
            'leaves' => $leaves,
            'activeLog' => $activeLog,
            'activeHours' => $activeLog ? $activeLog->workedHours($now) : 0,
            'upcomingShifts' => $upcomingShifts,
            'pendingLeaves' => DB::table('leave_forms')->where('emp_id', $employeeId)->where('status', 'pending')->count(),
        ]);
    }

    public function myPayslips(Request $request): View
    {
        abort_unless($request->user()->role === 'employee', 403);

        return view('employee-payslips', [
            'payrolls' => Payroll::where('emp_id', $request->user()->emp_id)
                ->orderByDesc('week_start')
                ->orderByDesc('payroll_id')
                ->get(),
        ]);
    }

    public function downloadPayslip(Request $request, Payroll $payroll): Response
    {
        abort_unless($request->user()->role === 'employee', 403);
        abort_unless((int) $payroll->emp_id === (int) $request->user()->emp_id, 404);
        abort_unless($payroll->payment_status === 'paid', 404);

        $payroll->load(['employee.department', 'employee.designation']);
        $periodDate = $payroll->week_start ?? $payroll->created_at;
        $filename = $periodDate
            ? 'payslip-'.$periodDate->format('Y-m-d').'.pdf'
            : "payslip-{$payroll->payroll_id}.pdf";

        return Pdf::loadView('payrolls.pdf', ['payroll' => $payroll])
            ->setPaper('a4')
            ->download($filename);
    }

    private function hours(object $log, Carbon $now): float
    {
        $start = Carbon::parse($log->clock_in);
        $end = $log->clock_out ? Carbon::parse($log->clock_out) : $now;

        return max(0, ($end->getTimestamp() - $start->getTimestamp()) / 60 - $log->break_minutes) / 60;
    }
}
