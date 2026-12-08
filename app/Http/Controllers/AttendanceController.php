<?php

namespace App\Http\Controllers;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    /**
     * 当日の勤務状態と勤怠登録画面を表示する。
     *
     * @return View 勤怠登録画面
     */
    public function index(): View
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

    /**
     * 出勤・退勤・休憩の打刻処理を行う。
     *
     * @param  Request  $request  打刻操作のリクエスト
     * @return RedirectResponse 勤怠登録画面へのリダイレクト
     */
    public function store(Request $request): RedirectResponse
    {
        $user = auth()->user();
        $now = Carbon::now();

        $attendance = AttendanceRecord::where('user_id', $user->id)
            ->whereDate('date', $now->toDateString())
            ->first();

        if ($request->action === 'clock_in') {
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
}
