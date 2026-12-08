<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\AttendanceRequest;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceRecordController extends Controller
{
    /**
     * ログインユーザーの月別勤怠一覧を表示する。
     *
     * @param  Request  $request  表示対象月のリクエスト
     * @return View 勤怠一覧画面
     */
    public function attendanceList(Request $request): View
    {
        $user = auth()->user();

        $date = $request->query('date')
            ? Carbon::parse($request->query('date'))
            : Carbon::now();

        $attendanceRecords = AttendanceRecord::with('attendanceBreaks')
            ->where('user_id', $user->id)
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $previousMonth = $date->copy()->subMonthNoOverflow()->format('Y-m');
        $nextMonth = $date->copy()->addMonthNoOverflow()->format('Y-m');

        $period = CarbonPeriod::create(
            $date->copy()->startOfMonth(),
            $date->copy()->endOfMonth()
        );

        $formattedAttendanceRecords = collect($period)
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

        return view('user.user-attendance-list', compact(
            'date',
            'previousMonth',
            'nextMonth',
            'formattedAttendanceRecords'
        ));
    }

    /**
     * ログインユーザーの勤怠詳細を表示する。
     *
     * @param  int  $id  勤怠記録ID
     * @return View 勤怠詳細画面
     */
    public function show(int $id): View
    {
        $user = auth()->user();

        $attendanceRecord = AttendanceRecord::with('attendanceBreaks')
            ->where('user_id', $user->id)
            ->findOrFail($id);

        $pendingRequest = $attendanceRecord->attendanceRequests()
            ->where('approval_status', '承認待ち')
            ->latest()
            ->first();

        $date = Carbon::parse($attendanceRecord->date);

        $breaks = $attendanceRecord->attendanceBreaks->map(function (AttendanceBreak $break): array {
            return [
                'break_in' => $break->break_in
                    ? Carbon::parse($break->break_in)->format('H:i')
                    : '',
                'break_out' => $break->break_out
                    ? Carbon::parse($break->break_out)->format('H:i')
                    : '',
            ];
        })->toArray();

        $data = [
            'id' => $attendanceRecord->id,
            'year' => $date->format('Y年'),
            'date' => $date->format('n月j日'),
            'clock_in' => $attendanceRecord->clock_in
                ? Carbon::parse($attendanceRecord->clock_in)->format('H:i')
                : '',
            'clock_out' => $attendanceRecord->clock_out
                ? Carbon::parse($attendanceRecord->clock_out)->format('H:i')
                : '',
            'breaks' => $breaks,
            'comment' => $attendanceRecord->comment ?? '',
            'application' => $pendingRequest,
        ];

        return view('user.user-detail', compact('user', 'data'));
    }

    /**
     * 勤怠記録の修正申請を登録する。
     *
     * @param  AttendanceCorrectionRequest  $request  検証済みの修正申請情報
     * @param  int  $id  勤怠記録ID
     * @return RedirectResponse 修正申請詳細画面または勤怠詳細画面へのリダイレクト
     */
    public function requestCorrection(AttendanceCorrectionRequest $request, int $id): RedirectResponse
    {
        $user = auth()->user();

        $attendanceRecord = AttendanceRecord::with('attendanceBreaks')
            ->where('user_id', $user->id)
            ->findOrFail($id);

        // 承認待ちの申請がある場合は再申請を禁止
        $hasPendingRequest = $attendanceRecord->attendanceRequests()
            ->where('approval_status', '承認待ち')
            ->exists();

        if ($hasPendingRequest) {
            return redirect('/attendance/detail/'.$id);
        }

        $validated = $request->validated();

        $attendanceRequest = DB::transaction(function () use ($attendanceRecord, $validated): AttendanceRequest {

            // 勤怠修正申請を保存
            $attendanceRequest = $attendanceRecord->attendanceRequests()->create([
                'clock_in' => $validated['new_clock_in'],
                'clock_out' => $validated['new_clock_out'],
                'comment' => $validated['comment'],
                'approval_status' => '承認待ち',
            ]);

            $breakIns = $validated['new_break_in'] ?? [];
            $breakOuts = $validated['new_break_out'] ?? [];

            $existingBreaks = $attendanceRecord->attendanceBreaks->values();

            foreach ($breakIns as $index => $breakIn) {
                $breakOut = $breakOuts[$index] ?? null;

                // 追加用の空欄は保存しない
                if (blank($breakIn) && blank($breakOut)) {
                    continue;
                }

                $attendanceRequest->attendanceRequestBreaks()->create([
                    'attendance_break_id' => $existingBreaks->get($index)?->id,
                    'break_in' => $breakIn,
                    'break_out' => $breakOut,
                ]);
            }

            return $attendanceRequest;
        });

        return redirect('/application/'.$attendanceRequest->id);
    }
}
