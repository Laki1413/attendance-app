<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceRecordResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isDetail = $request->routeIs('attendance-records.show');

        return [
            'id' => $this->id,
            'user_id' => $this->when(
                ! $isDetail,
                fn () => $this->user_id
            ),
            'user_name' => $this->when(
                ! $isDetail,
                fn () => $this->whenLoaded('user', fn () => $this->user->name)
            ),
            'user' => $this->when(
                $isDetail,
                fn () => new UserResource($this->whenLoaded('user'))
            ),
            'date' => $this->date,
            'clock_in' => $this->clock_in,
            'clock_out' => $this->clock_out,
            'total_time' => $this->when(
                ! $isDetail,
                fn () => $this->formatDuration($this->total_time)
            ),
            'total_break_time' => $this->when(
                ! $isDetail,
                fn () => $this->formatDuration($this->total_break_time)
            ),
            'breaks' => $this->when(
                $isDetail,
                fn () => AttendanceBreakResource::collection(
                    $this->whenLoaded('attendanceBreaks')
                )
            ),
            'applications' => ApplicationResource::collection(
                $this->whenLoaded('attendanceRequests')
            ),
            'comment' => $this->comment,
        ];
    }

    private function formatDuration(?string $duration): ?string
    {
        return $duration === null ? null : substr($duration, 0, -3);
    }
}
