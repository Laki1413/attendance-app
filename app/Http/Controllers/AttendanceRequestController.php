<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRequest;
use Carbon\Carbon;

class AttendanceRequestController extends Controller
{
    public function index()
    {
        $user = auth()->user();

        $applications = AttendanceRequest::with('attendanceRecord')
            ->whereHas('attendanceRecord', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->latest()
            ->get();

        $formattedApplications = $applications->map(function ($application) {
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

    public function show($id)
    {
        $user = auth()->user();

        $application = AttendanceRequest::with([
            'attendanceRecord',
            'attendanceRequestBreaks',
        ])
            ->whereHas('attendanceRecord', function ($query) use ($user) {
                $query->where('user_id', $user->id);
            })
            ->findOrFail($id);

        $date = Carbon::parse($application->attendanceRecord->date);

        $breaks = $application->attendanceRequestBreaks->map(function ($break) {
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
