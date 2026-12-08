<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRequest;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AdminAttendanceRequestController extends Controller
{
    /**
     * 一般ユーザーの修正申請一覧を表示する。
     *
     * @return View 管理者用修正申請一覧画面
     */
    public function index(): View
    {
        $applications = AttendanceRequest::with('attendanceRecord.user')
            ->whereHas('attendanceRecord.user', function (Builder $query): void {
                $query->where('admin_status', 0);
            })
            ->orderBy('created_at', 'desc')
            ->get();

        $applications->each(function (AttendanceRequest $application): void {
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
        });

        return view('admin.admin-application-list', compact('applications'));
    }

    /**
     * 指定された修正申請の詳細を表示する。
     *
     * @param  int  $id  修正申請ID
     * @return View 管理者用修正申請詳細画面
     */
    public function show(int $id): View
    {
        $application = AttendanceRequest::with([
            'attendanceRecord.user',
            'attendanceRequestBreaks',
        ])
            ->whereHas('attendanceRecord.user', function (Builder $query): void {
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

    /**
     * 修正申請を承認し、勤怠記録と休憩情報に反映する。
     *
     * @param  int  $id  修正申請ID
     * @return RedirectResponse 修正申請一覧画面へのリダイレクト
     */
    public function approve(int $id): RedirectResponse
    {
        DB::transaction(function () use ($id): void {

            // 対象の申請を取得し、二重承認を防ぐ
            $application = AttendanceRequest::whereHas(
                'attendanceRecord.user',
                function (Builder $query): void {
                    $query->where('admin_status', 0);
                }
            )
                ->lockForUpdate()
                ->findOrFail($id);

            if ($application->approval_status !== '承認待ち') {
                abort(409, 'この申請はすでに処理されています。');
            }

            $attendanceRecord = $application->attendanceRecord;

            // 出勤・退勤時刻と備考を更新
            $attendanceRecord->update([
                'clock_in' => $application->clock_in,
                'clock_out' => $application->clock_out,
                'comment' => $application->comment,
            ]);

            $requestBreaks = $application->attendanceRequestBreaks;
            $approvedBreakIds = [];

            foreach ($requestBreaks as $requestBreak) {
                $breakData = [
                    'break_in' => $requestBreak->break_in,
                    'break_out' => $requestBreak->break_out,
                ];

                if ($requestBreak->attendance_break_id) {
                    // 既存の休憩を更新
                    $attendanceBreak = $attendanceRecord->attendanceBreaks()
                        ->findOrFail($requestBreak->attendance_break_id);

                    $attendanceBreak->update($breakData);
                } else {
                    // 新しい休憩を追加
                    $attendanceBreak = $attendanceRecord->attendanceBreaks()
                        ->create($breakData);
                }

                $approvedBreakIds[] = $attendanceBreak->id;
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
