<?php

namespace App\Http\Controllers;

use App\Http\Requests\AttendanceCorrectionRequest;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AttendanceController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        $now = Carbon::now();

        $todayAttendance = AttendanceRecord::where('user_id', $user->id)
            ->whereDate('date', $now->toDateString())
            ->first();

        if (! $todayAttendance && $user->attendance_status !== '勤務外') {
            $user->update([
                'attendance_status' => '勤務外',
            ]);
        }

        $formattedDate = $now->isoFormat('YYYY年M月D日(ddd)');
        $formattedTime = $now->format('H:i');

        return view('user.attendance-register', compact(
            'user',
            'formattedDate',
            'formattedTime'
        ));
    }

    public function store(Request $request)
    {
        $user = auth()->user();
        $now = Carbon::now();

        if ($request->action === 'clock_in') {
            $attendance = AttendanceRecord::where('user_id', $user->id)
                ->whereDate('date', $now->toDateString())
                ->first();

            if (! $attendance) {
                AttendanceRecord::create([
                    'user_id' => $user->id,
                    'date' => $now->toDateString(),
                    'clock_in' => $now->format('H:i:s'),
                ]);
            }

            $user->update([
                'attendance_status' => '出勤中',
            ]);
        }

        if ($request->action === 'break_in') {
            $attendance = AttendanceRecord::where('user_id', $user->id)
                ->whereDate('date', $now->toDateString())
                ->first();

            if ($attendance) {
                AttendanceBreak::create([
                    'attendance_record_id' => $attendance->id,
                    'break_in' => $now->format('H:i:s'),
                ]);

                $user->update([
                    'attendance_status' => '休憩中',
                ]);
            }
        }

        if ($request->action === 'break_out') {
            $attendance = AttendanceRecord::where('user_id', $user->id)
                ->whereDate('date', $now->toDateString())
                ->first();

            if ($attendance) {
                $attendanceBreak = AttendanceBreak::where(
                    'attendance_record_id',
                    $attendance->id
                )
                    ->whereNull('break_out')
                    ->latest('id')
                    ->first();

                if ($attendanceBreak) {
                    $attendanceBreak->update([
                        'break_out' => $now->format('H:i:s'),
                    ]);

                    $user->update([
                        'attendance_status' => '出勤中',
                    ]);
                }
            }
        }

        if ($request->action === 'clock_out') {
            $attendance = AttendanceRecord::where('user_id', $user->id)
                ->whereDate('date', $now->toDateString())
                ->first();

            if (
                $attendance && ! $attendance->clock_out
                && $user->attendance_status === '出勤中'
            ) {

                $attendance->update([
                    'clock_out' => $now->format('H:i:s'),
                ]);

                $user->update([
                    'attendance_status' => '退勤済',
                ]);
            }
        }

        return redirect('/attendance');
    }

    public function attendanceList(Request $request)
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

        $formattedAttendanceRecords = collect();

        $startOfMonth = $date->copy()->startOfMonth();
        $endOfMonth = $date->copy()->endOfMonth();

        for ($day = $startOfMonth->copy(); $day->lte($endOfMonth); $day->addDay()) {
            $attendanceRecord = $attendanceRecords->get($day->toDateString());
            if (! $attendanceRecord) {
                $formattedAttendanceRecords->push([
                    'id' => null,
                    'date' => $day->isoFormat('MM/DD(ddd)'),
                    'clock_in' => '',
                    'clock_out' => '',
                    'total_break_time' => '',
                    'total_time' => '',
                ]);

                continue;
            }
            $totalBreakMinutes = 0;

            foreach ($attendanceRecord->attendanceBreaks as $attendanceBreak) {
                if ($attendanceBreak->break_in && $attendanceBreak->break_out) {
                    $breakIn = Carbon::parse($attendanceBreak->break_in)->startOfMinute();
                    $breakOut = Carbon::parse($attendanceBreak->break_out)->startOfMinute();

                    $totalBreakMinutes += $breakIn->diffInMinutes($breakOut);
                }
            }

            $totalWorkMinutes = null;

            if ($attendanceRecord->clock_in && $attendanceRecord->clock_out) {
                $clockIn = Carbon::parse($attendanceRecord->clock_in)->startOfMinute();
                $clockOut = Carbon::parse($attendanceRecord->clock_out)->startOfMinute();

                $totalWorkMinutes = $clockIn->diffInMinutes($clockOut) - $totalBreakMinutes;
            }

            $formatMinutes = function ($minutes) {
                return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
            };

            $formattedRecord = [
                'id' => $attendanceRecord->id,
                'date' => Carbon::parse($attendanceRecord->date)->isoFormat('MM/DD(ddd)'),
                'clock_in' => $attendanceRecord->clock_in
                    ? Carbon::parse($attendanceRecord->clock_in)->format('H:i')
                    : '',
                'clock_out' => $attendanceRecord->clock_out
                    ? Carbon::parse($attendanceRecord->clock_out)->format('H:i')
                    : '',
                'total_break_time' => $totalBreakMinutes > 0
                    ? $formatMinutes($totalBreakMinutes)
                    : '',
                'total_time' => $totalWorkMinutes !== null
                    ? $formatMinutes(max(0, $totalWorkMinutes))
                    : '',
            ];
            $formattedAttendanceRecords->push($formattedRecord);
        }

        return view('user.user-attendance-list', compact(
            'date',
            'previousMonth',
            'nextMonth',
            'formattedAttendanceRecords'
        ));
    }

    public function show($id)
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

        $breaks = $attendanceRecord->attendanceBreaks->map(function ($break) {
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

    public function requestCorrection(AttendanceCorrectionRequest $request, $id)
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

        DB::transaction(function () use ($attendanceRecord, $validated) {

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
        });

        return redirect('/attendance/detail/'.$id);
    }
}
