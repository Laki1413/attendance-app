<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRequest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AdminAttendanceRequestController extends Controller
{
    public function index()
    {
        $applications = AttendanceRequest::with('attendanceRecord.user')
            ->whereHas('attendanceRecord.user', function ($query) {
                $query->where('admin_status', 0);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        foreach ($applications as $application) {
            $application->setRelation(
                'user',
                $application->attendanceRecord->user
            );

            $application->setRelation(
                'AttendanceRecord',
                $application->attendanceRecord
            );

            $application->setAttribute(
                'application_date',
                $application->created_at
            );
        }

        return view('admin.admin-application-list', compact('applications'));
    }

    public function show($id)
    {
        $application = AttendanceRequest::with([
            'attendanceRecord.user',
            'attendanceRequestBreaks',
        ])
            ->whereHas('attendanceRecord.user', function ($query) {
                $query->where('admin_status', 0);
            })
            ->findOrFail($id);

        $user = $application->attendanceRecord->user;

        $application->setAttribute(
            'new_date',
            Carbon::parse($application->attendanceRecord->date)
        );

        $application->setAttribute(
            'new_clock_in',
            Carbon::parse($application->clock_in)->format('H:i')
        );

        $application->setAttribute(
            'new_clock_out',
            Carbon::parse($application->clock_out)->format('H:i')
        );

        $application->setRelation(
            'proposalBreaks',
            $application->attendanceRequestBreaks
        );

        return view('admin.admin-application-detail', compact('application', 'user'));
    }

    public function approve($id)
    {
        DB::transaction(function () use ($id) {

            // 対象の申請を取得し、二重承認を防ぐ
            $application = AttendanceRequest::whereHas(
                'attendanceRecord.user',
                function ($query) {
                    $query->where('admin_status', 0);
                }
            )
                ->lockForUpdate()
                ->findOrFail($id);

            if ($application->approval_status !== '承認待ち') {
                abort(409, 'この申請はすでに処理されています。');
            }

            // 対象の勤怠記録を取得
            $attendanceRecord = $application->attendanceRecord;

            // 出勤・退勤時刻と備考を更新
            $attendanceRecord->update([
                'clock_in' => $application->clock_in,
                'clock_out' => $application->clock_out,
                'comment' => $application->comment,
            ]);

            // 申請された休憩情報を取得
            $requestBreaks = $application->attendanceRequestBreaks;

            $approvedBreakIds = [];

            foreach ($requestBreaks as $requestBreak) {

                if ($requestBreak->attendance_break_id) {

                    // 既存の休憩を更新
                    $attendanceBreak = $attendanceRecord->attendanceBreaks()
                        ->findOrFail($requestBreak->attendance_break_id);

                    $attendanceBreak->update([
                        'break_in' => $requestBreak->break_in,
                        'break_out' => $requestBreak->break_out,
                    ]);

                    $approvedBreakIds[] = $attendanceBreak->id;

                } else {

                    // 新しい休憩を追加
                    $attendanceBreak = $attendanceRecord->attendanceBreaks()->create([
                        'break_in' => $requestBreak->break_in,
                        'break_out' => $requestBreak->break_out,
                    ]);

                    $approvedBreakIds[] = $attendanceBreak->id;
                }
            }

            // 申請に含まれない既存の休憩を削除
            $attendanceRecord->attendanceBreaks()
                ->whereNotIn('id', $approvedBreakIds)
                ->delete();

            // 申請を承認済みに変更
            $application->update([
                'approval_status' => '承認済み',
            ]);
        });

        return redirect('/stamp_correction_request/list');
    }
}
