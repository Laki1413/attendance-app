<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRequest;
use App\Models\AttendanceRequestBreak;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;

class AttendanceRequestController extends Controller
{
    /**
     * ログインユーザーの修正申請一覧を表示する。
     *
     * @return View 修正申請一覧画面
     */
    public function index(): View
    {
        $user = auth()->user();

        $applications = AttendanceRequest::with('attendanceRecord')
            ->whereHas('attendanceRecord', function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id);
            })
            ->latest()
            ->get();

        $formattedApplications = $applications->map(function (AttendanceRequest $application): array {
            return [
                'id' => $application->id,
                'approval_status' => $application->approval_status,
                'date' => Carbon::parse($application->attendanceRecord->date)->format('Y/m/d'),
                'comment' => $application->comment,
                'application_date' => Carbon::parse($application->created_at)->format('Y/m/d'),
            ];
        });

        return view('user.user-application-list', compact('user', 'formattedApplications'));
    }

    /**
     * ログインユーザーの修正申請内容を表示する。
     *
     * @param  int  $id  修正申請ID
     * @return View 修正申請詳細画面
     */
    public function show(int $id): View
    {
        $user = auth()->user();

        $application = AttendanceRequest::with([
            'attendanceRecord',
            'attendanceRequestBreaks',
        ])
            ->whereHas('attendanceRecord', function (Builder $query) use ($user): void {
                $query->where('user_id', $user->id);
            })
            ->findOrFail($id);

        $date = Carbon::parse($application->attendanceRecord->date);

        $breaks = $application->attendanceRequestBreaks->map(function (AttendanceRequestBreak $break): array {
            return [
                'break_in' => Carbon::parse($break->break_in)->format('H:i'),
                'break_out' => Carbon::parse($break->break_out)->format('H:i'),
            ];
        })->toArray();

        $data = [
            'id' => $application->attendance_record_id,
            'year' => $date->format('Y年'),
            'date' => $date->format('n月j日'),
            'clock_in' => Carbon::parse($application->clock_in)->format('H:i'),
            'clock_out' => Carbon::parse($application->clock_out)->format('H:i'),
            'breaks' => $breaks,
            'comment' => $application->comment,
            'application' => $application,
        ];

        return view('user.user-detail', compact('user', 'data'));
    }
}
