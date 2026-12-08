<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminStaffController extends Controller
{
    /**
     * 一般ユーザーのスタッフ一覧を表示する。
     *
     * @return View スタッフ一覧画面
     */
    public function index(): View
    {
        $users = User::where('admin_status', 0)->get();

        return view('admin.staff-list', compact('users'));
    }

    /**
     * 指定されたスタッフの月別勤怠一覧を表示する。
     *
     * @param  Request  $request  表示対象月のリクエスト
     * @param  int  $id  スタッフのユーザーID
     * @return View スタッフ別勤怠一覧画面
     */
    public function show(Request $request, int $id): View
    {
        $user = User::where('admin_status', 0)->findOrFail($id);

        $date = $request->query('date')
            ? Carbon::parse($request->query('date'))
            : Carbon::now();

        $previousMonth = $date->copy()->subMonthNoOverflow()->format('Y-m');
        $nextMonth = $date->copy()->addMonthNoOverflow()->format('Y-m');

        $formattedAttendanceRecords = $this->getFormattedAttendanceRecords($user, $date);

        return view('admin.staff-attendance-list', compact(
            'user',
            'date',
            'previousMonth',
            'nextMonth',
            'formattedAttendanceRecords'
        ));
    }

    /**
     * 指定されたスタッフの月別勤怠情報をCSV形式で出力する。
     *
     * @param  Request  $request  スタッフIDと対象月のリクエスト
     * @return StreamedResponse CSVファイル
     */
    public function export(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'year_month' => ['required', 'date_format:Y-m'],
        ]);

        $user = User::where('admin_status', 0)
            ->findOrFail($validated['user_id']);

        $date = Carbon::createFromFormat('!Y-m', $validated['year_month']);

        $formattedAttendanceRecords = $this->getFormattedAttendanceRecords($user, $date);

        $filename = 'attendance_'.$user->id.'_'.$date->format('Y-m').'.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $callback = function () use ($formattedAttendanceRecords): void {
            $file = fopen('php://output', 'w');

            fwrite($file, "\xEF\xBB\xBF");

            fputcsv($file, [
                '日付',
                '出勤',
                '退勤',
                '休憩',
                '合計',
            ]);

            foreach ($formattedAttendanceRecords as $record) {
                fputcsv($file, [
                    $record['date'],
                    $record['clock_in'],
                    $record['clock_out'],
                    $record['total_break_time']
                    ? Carbon::parse($record['total_break_time'])->format('G:i')
                    : '',
                    $record['total_time']
                    ? Carbon::parse($record['total_time'])->format('G:i')
                    : '',
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * 指定されたユーザーの月別勤怠情報を一覧表示用に整形する。
     *
     * @param  User  $user  対象ユーザー
     * @param  Carbon  $date  表示対象月
     * @return Collection 整形済みの月別勤怠情報
     */
    private function getFormattedAttendanceRecords(User $user, Carbon $date): Collection
    {
        $attendanceRecords = AttendanceRecord::with('attendanceBreaks')
            ->where('user_id', $user->id)
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $period = CarbonPeriod::create(
            $date->copy()->startOfMonth(),
            $date->copy()->endOfMonth()
        );

        return collect($period)
            ->map(function (Carbon $day) use ($attendanceRecords): array {
                $attendanceRecord = $attendanceRecords->get($day->toDateString());

                return [
                    'id' => $attendanceRecord?->id,
                    'date' => $day->isoFormat('MM/DD(ddd)'),
                    'clock_in' => $attendanceRecord?->clock_in
                        ? Carbon::parse($attendanceRecord->clock_in)->format('H:i')
                        : '',
                    'clock_out' => $attendanceRecord?->clock_out
                        ? Carbon::parse($attendanceRecord->clock_out)->format('H:i')
                        : '',
                    'total_break_time' => $attendanceRecord?->total_break_time ?? '',
                    'total_time' => $attendanceRecord?->total_time ?? '',
                ];
            });
    }
}
