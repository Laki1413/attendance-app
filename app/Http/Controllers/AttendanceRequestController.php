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

        $application = AttendanceRequest::whereHas('attendanceRecord', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })->findOrFail($id);

        return redirect('/attendance/detail/'.$application->attendance_record_id);
    }
}
