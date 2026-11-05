<?php

namespace App\Http\Controllers;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Http\Request;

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
}
