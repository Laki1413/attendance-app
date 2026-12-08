<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdminAttendanceRequest;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAttendanceController extends Controller
{
    public function index(Request $request)
    {
        $date = $request->query('date')
            ? Carbon::parse($request->query('date'))
            : Carbon::today();

        $previousDay = $date->copy()->subDay()->format('Y-m-d');
        $nextDay = $date->copy()->addDay()->format('Y-m-d');

        $users = User::where('admin_status', 0)
            ->orderBy('id')
            ->get();

        $attendanceRecords = AttendanceRecord::with(['user', 'attendanceBreaks'])
            ->whereDate('date', $date->toDateString())
            ->orderBy('user_id')
            ->get();

        return view('admin.admin-attendance-list', compact(
            'date',
            'previousDay',
            'nextDay',
            'users',
            'attendanceRecords'
        ));
    }

    public function show($id)
    {
        $record = AttendanceRecord::with([
            'user',
            'attendanceBreaks' => fn ($query) => $query->orderBy('id'),
        ])->findOrFail($id);

        $user = $record->user;

        $attendanceRecord = [
            'id' => $record->id,
            'year' => Carbon::parse($record->date)->format('Y年'),
            'date' => Carbon::parse($record->date)->format('n月j日'),
            'clock_in' => $record->clock_in
                ? Carbon::parse($record->clock_in)->format('H:i')
                : '',
            'clock_out' => $record->clock_out
                ? Carbon::parse($record->clock_out)->format('H:i')
                : '',
            'breaks' => $record->attendanceBreaks->map(function ($break) {
                return [
                    'id' => $break->id,
                    'break_in' => $break->break_in
                        ? Carbon::parse($break->break_in)->format('H:i')
                        : '',
                    'break_out' => $break->break_out
                        ? Carbon::parse($break->break_out)->format('H:i')
                        : '',
                ];
            })->toArray(),
            'comment' => $record->comment ?? '',
        ];

        return view('admin.admin-detail', compact('user', 'attendanceRecord'));
    }

    public function update(AdminAttendanceRequest $request, $id)
    {
        $validated = $request->validated();

        DB::transaction(function () use ($id, $validated) {
            $attendanceRecord = AttendanceRecord::findOrFail($id);

            // 出勤・退勤・備考を更新
            $attendanceRecord->update([
                'clock_in' => $validated['new_clock_in'],
                'clock_out' => $validated['new_clock_out'],
                'comment' => $validated['comment'],
            ]);

            // 既存の休憩をID順に取得
            $breaks = $attendanceRecord->attendanceBreaks()
                ->orderBy('id')
                ->get();

            $breakIns = $validated['new_break_in'] ?? [];
            $breakOuts = $validated['new_break_out'] ?? [];

            foreach ($breakIns as $index => $breakIn) {
                $breakOut = $breakOuts[$index] ?? null;

                // 休憩欄が両方空欄の場合は既存の休憩を削除
                if (blank($breakIn) && blank($breakOut)) {
                    if (isset($breaks[$index])) {
                        $breaks[$index]->delete();
                    }

                    continue;
                }

                if (isset($breaks[$index])) {
                    // 既存の休憩を更新
                    $breaks[$index]->update([
                        'break_in' => $breakIn,
                        'break_out' => $breakOut,
                    ]);
                } else {
                    // 新しい休憩を登録
                    $attendanceRecord->attendanceBreaks()->create([
                        'break_in' => $breakIn,
                        'break_out' => $breakOut,
                    ]);
                }
            }
        });

        return redirect('/admin/attendance/'.$id);
    }
}
