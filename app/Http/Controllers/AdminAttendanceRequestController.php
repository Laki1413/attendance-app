<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRequest;
use Carbon\Carbon;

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
}
