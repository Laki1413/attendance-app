<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use Carbon\Carbon;

class AttendanceReportController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $now = Carbon::now();

        $startDate = $now->copy()->startOfMonth()->subMonths(5);
        $endDate = $now->copy()->endOfMonth();

        $attendanceRecords = AttendanceRecord::with('attendanceBreaks')
            ->where('user_id', $user->id)
            ->whereBetween('date', [
                $startDate->toDateString(),
                $endDate->toDateString(),
            ])
            ->orderBy('date')
            ->get();

        $monthlyTrend = [];

        for ($i = 0; $i < 6; $i++) {
            $month = $startDate->copy()->addMonths($i)->format('Y-m');

            $monthlyTrend[$month] = [
                'month' => $month,
                'work_minutes' => 0,
                'overtime_minutes' => 0,
            ];
        }

        $totalWorkMinutes = 0;
        $totalOvertimeMinutes = 0;
        $workDays = 0;

        $currentMonth = $now->format('Y-m');

        $anomalies = [
            'late_count' => 0,
            'early_leave_count' => 0,
            'long_work_count' => 0,
        ];

        foreach ($attendanceRecords as $attendanceRecord) {
            $month = Carbon::parse($attendanceRecord->date)->format('Y-m');

            if ($month === $currentMonth) {
                if (
                    $attendanceRecord->clock_in &&
                    Carbon::parse($attendanceRecord->clock_in)->format('H:i') > '09:00'
                ) {
                    $anomalies['late_count']++;
                }

                if (
                    $attendanceRecord->clock_out &&
                    Carbon::parse($attendanceRecord->clock_out)->format('H:i') < '18:00'
                ) {
                    $anomalies['early_leave_count']++;
                }
            }

            $totalTime = $attendanceRecord->total_time;

            if ($totalTime === null) {
                continue;
            }

            [$hours, $minutes] = explode(':', $totalTime);

            $workMinutes = (int) $hours * 60 + (int) $minutes;
            $overtimeMinutes = max(0, $workMinutes - 8 * 60);

            $totalWorkMinutes += $workMinutes;
            $totalOvertimeMinutes += $overtimeMinutes;
            $workDays++;

            $monthlyTrend[$month]['work_minutes'] += $workMinutes;
            $monthlyTrend[$month]['overtime_minutes'] += $overtimeMinutes;

            if ($month === $currentMonth && $workMinutes > 10 * 60) {
                $anomalies['long_work_count']++;
            }
        }

        $summary = [
            'total_work_minutes' => $totalWorkMinutes,
            'total_overtime_minutes' => $totalOvertimeMinutes,
            'avg_work_minutes' => $workDays > 0
                ? (int) round($totalWorkMinutes / $workDays)
                : 0,
        ];

        return view('reports.index', compact(
            'summary',
            'monthlyTrend',
            'anomalies'
        ));
    }
}
