<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    /**
     * 管理者にすべての操作を許可する。
     *
     * @param  User  $user  操作するユーザー
     * @param  string  $ability  操作名
     * @return bool|null 認可結果または個別の認可処理への委譲
     */
    public function before(User $user, string $ability): ?bool
    {
        if ($user->admin_status) {
            return true;
        }

        return null;
    }

    /**
     * 対象の勤怠記録を更新する権限があるか確認する。
     *
     * @param  User  $user  操作するユーザー
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠記録
     * @return bool 更新権限の有無
     */
    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }

    /**
     * 対象の勤怠記録を削除する権限があるか確認する。
     *
     * @param  User  $user  操作するユーザー
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠記録
     * @return bool 削除権限の有無
     */
    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }
}
