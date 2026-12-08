<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendanceBreaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class);
    }

    public function attendanceRequests(): HasMany
    {
        return $this->hasMany(AttendanceRequest::class);
    }

    /**
     * 合計休憩時間を取得する。
     *
     * @return string|null 合計休憩時間（HH:mm:ss形式）
     */
    public function getTotalBreakTimeAttribute(): ?string
    {
        $totalMinutes = $this->calculateTotalBreakMinutes();

        return $totalMinutes > 0
            ? sprintf('%02d:%02d:00', intdiv($totalMinutes, 60), $totalMinutes % 60)
            : null;
    }

    /**
     * 休憩時間を除いた合計勤務時間を取得する。
     *
     * @return string|null 合計勤務時間（HH:mm:ss形式）
     */
    public function getTotalTimeAttribute(): ?string
    {
        if (! $this->clock_in || ! $this->clock_out) {
            return null;
        }

        $clockIn = Carbon::parse($this->clock_in)->startOfMinute();
        $clockOut = Carbon::parse($this->clock_out)->startOfMinute();

        $totalMinutes = $clockIn->diffInMinutes($clockOut)
            - $this->calculateTotalBreakMinutes();

        $totalMinutes = max(0, $totalMinutes);

        return sprintf('%02d:%02d:00', intdiv($totalMinutes, 60), $totalMinutes % 60);
    }

    /**
     * 終了済みの休憩時間を集計する。
     *
     * @return int 合計休憩時間（分）
     */
    private function calculateTotalBreakMinutes(): int
    {
        return $this->attendanceBreaks
            ->filter(fn (AttendanceBreak $break): bool => $break->break_in && $break->break_out)
            ->sum(function (AttendanceBreak $break): int {
                $breakIn = Carbon::parse($break->break_in)->startOfMinute();
                $breakOut = Carbon::parse($break->break_out)->startOfMinute();

                return $breakIn->diffInMinutes($breakOut);
            });
    }
}
