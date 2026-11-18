<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AttendanceRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'date',
        'clock_in',
        'clock_out',
        'comment',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function attendanceBreaks()
    {
        return $this->hasMany(AttendanceBreak::class);
    }

    public function attendanceRequests()
    {
        return $this->hasMany(AttendanceRequest::class);
    }

    public function getTotalBreakTimeAttribute()
    {
        $totalMinutes = 0;

        foreach ($this->attendanceBreaks as $break) {
            if ($break->break_in && $break->break_out) {
                $breakIn = Carbon::parse($break->break_in)->startOfMinute();
                $breakOut = Carbon::parse($break->break_out)->startOfMinute();

                $totalMinutes += $breakIn->diffInMinutes($breakOut);
            }
        }

        return $totalMinutes > 0
            ? sprintf('%02d:%02d:00', intdiv($totalMinutes, 60), $totalMinutes % 60)
            : null;
    }

    public function getTotalTimeAttribute()
    {
        if (! $this->clock_in || ! $this->clock_out) {
            return null;
        }

        $clockIn = Carbon::parse($this->clock_in)->startOfMinute();
        $clockOut = Carbon::parse($this->clock_out)->startOfMinute();

        $totalMinutes = $clockIn->diffInMinutes($clockOut);

        foreach ($this->attendanceBreaks as $break) {
            if ($break->break_in && $break->break_out) {
                $breakIn = Carbon::parse($break->break_in)->startOfMinute();
                $breakOut = Carbon::parse($break->break_out)->startOfMinute();

                $totalMinutes -= $breakIn->diffInMinutes($breakOut);
            }
        }

        $totalMinutes = max(0, $totalMinutes);

        return sprintf('%02d:%02d:00', intdiv($totalMinutes, 60), $totalMinutes % 60);
    }
}
