<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class AttendanceReportController extends Controller
{
    private const REPORT_MONTHS = 6;

    private const STANDARD_WORK_MINUTES = 8 * 60;

    private const LONG_WORK_MINUTES = 10 * 60;

    private const STANDARD_CLOCK_IN = '09:00';

    private const STANDARD_CLOCK_OUT = '18:00';

    /**
     * 過去6ヶ月の勤怠統計を表示する。
     *
     * @return View マイ勤怠レポート画面
     */
    public function index(): View
    {
        $user = auth()->user();
        $now = Carbon::now();

        $startDate = $now->copy()->startOfMonth()
            ->subMonths(self::REPORT_MONTHS - 1);
        $endDate = $now->copy()->endOfMonth();

        $attendanceRecords = AttendanceRecord::with('attendanceBreaks')
            ->where('user_id', $user->id)
            ->whereBetween('date', [
                $startDate->toDateString(),
                $endDate->toDateString(),
            ])
            ->orderBy('date')
            ->get();

        $records = $attendanceRecords->map(function (AttendanceRecord $record): array {
            $totalTime = $record->total_time;
            $workMinutes = null;

            if ($totalTime !== null) {
                [$hours, $minutes] = explode(':', $totalTime);

                $workMinutes = (int) $hours * 60 + (int) $minutes;
            }

            return [
                'month' => Carbon::parse($record->date)->format('Y-m'),
                'clock_in' => $record->clock_in
                    ? Carbon::parse($record->clock_in)->format('H:i')
                    : null,
                'clock_out' => $record->clock_out
                    ? Carbon::parse($record->clock_out)->format('H:i')
                    : null,
                'work_minutes' => $workMinutes,
                'overtime_minutes' => $workMinutes !== null
                    ? max(0, $workMinutes - self::STANDARD_WORK_MINUTES)
                    : 0,
            ];
        });

        $completedRecords = $records->filter(
            fn (array $record): bool => $record['work_minutes'] !== null
        );

        $summary = $this->calculateSummary($completedRecords);
        $monthlyTrend = $this->calculateMonthlyTrend($completedRecords, $startDate);
        $anomalies = $this->detectAnomalies($records, $now->format('Y-m'));

        return view('reports.index', compact(
            'summary',
            'monthlyTrend',
            'anomalies'
        ));
    }

    /**
     * 基本サマリーを集計する。
     *
     * @param  Collection  $records  勤務時間が確定した勤怠情報
     * @return array 合計勤務時間・残業時間・平均勤務時間
     */
    private function calculateSummary(Collection $records): array
    {
        return [
            'total_work_minutes' => $records->sum('work_minutes'),
            'total_overtime_minutes' => $records->sum('overtime_minutes'),
            'avg_work_minutes' => (int) round(
                $records->avg('work_minutes') ?? 0
            ),
        ];
    }

    /**
     * 過去6ヶ月の月別勤務時間と残業時間を集計する。
     *
     * @param  Collection  $records  勤務時間が確定した勤怠情報
     * @param  Carbon  $startDate  集計開始日
     * @return array 月別の勤怠統計
     */
    private function calculateMonthlyTrend(Collection $records, Carbon $startDate): array
    {
        $groupedRecords = $records->groupBy('month');

        return collect(range(0, self::REPORT_MONTHS - 1))
            ->mapWithKeys(function (int $offset) use ($groupedRecords, $startDate): array {
                $month = $startDate->copy()->addMonths($offset)->format('Y-m');
                $monthlyRecords = $groupedRecords->get($month, collect());

                return [
                    $month => [
                        'month' => $month,
                        'work_minutes' => $monthlyRecords->sum('work_minutes'),
                        'overtime_minutes' => $monthlyRecords->sum('overtime_minutes'),
                    ],
                ];
            })
            ->all();
    }

    /**
     * 当月の遅刻・早退・長時間勤務の件数を集計する。
     *
     * @param  Collection  $records  勤怠情報
     * @param  string  $currentMonth  集計対象月（Y-m形式）
     * @return array 異常検知の集計結果
     */
    private function detectAnomalies(Collection $records, string $currentMonth): array
    {
        $currentRecords = $records->where('month', $currentMonth);

        return [
            'late_count' => $currentRecords->filter(
                fn (array $record): bool => $record['clock_in'] !== null
                    && $record['clock_in'] > self::STANDARD_CLOCK_IN
            )->count(),
            'early_leave_count' => $currentRecords->filter(
                fn (array $record): bool => $record['clock_out'] !== null
                    && $record['clock_out'] < self::STANDARD_CLOCK_OUT
            )->count(),
            'long_work_count' => $currentRecords->filter(
                fn (array $record): bool => $record['work_minutes'] !== null
                    && $record['work_minutes'] > self::LONG_WORK_MINUTES
            )->count(),
        ];
    }
}
