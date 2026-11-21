<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

class AdminStaffController extends Controller
{
    public function index()
    {
        $users = User::where('admin_status', 0)->get();

        return view('admin.staff-list', compact('users'));
    }

    public function show(Request $request, $id)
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

    public function export(Request $request)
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

        $callback = function () use ($formattedAttendanceRecords) {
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

    private function getFormattedAttendanceRecords(User $user, Carbon $date)
    {
        $attendanceRecords = AttendanceRecord::with('attendanceBreaks')
            ->where('user_id', $user->id)
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->orderBy('date')
            ->get()
            ->keyBy('date');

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

            $formattedAttendanceRecords->push([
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
            ]);
        }

        return $formattedAttendanceRecords;
    }
}
