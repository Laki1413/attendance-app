<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IndexAttendanceRecordRequest;
use App\Http\Requests\Api\V1\StoreAttendanceRecordRequest;
use App\Http\Requests\Api\V1\UpdateAttendanceRecordRequest;
use App\Http\Resources\AttendanceRecordResource;
use App\Models\AttendanceRecord;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AttendanceRecordController extends Controller
{
    /**
     * 検索条件に一致する勤怠記録一覧を取得する。
     *
     * @param  IndexAttendanceRecordRequest  $request  検索条件とページ情報
     * @return AnonymousResourceCollection 勤怠記録一覧
     */
    public function index(IndexAttendanceRecordRequest $request): AnonymousResourceCollection
    {
        $validated = $request->validated();

        $attendanceRecords = AttendanceRecord::with(['user', 'attendanceBreaks'])
            ->when($validated['user_id'] ?? null, function (Builder $query, int $userId): void {
                $query->where('user_id', $userId);
            })
            ->when($validated['date'] ?? null, function (Builder $query, string $date): void {
                $query->whereDate('date', $date);
            })
            ->when($validated['month'] ?? null, function (Builder $query, string $month): void {
                $query->whereYear('date', substr($month, 0, 4))
                    ->whereMonth('date', substr($month, 5, 2));
            })
            ->latest('date')
            ->paginate(
                $validated['per_page'] ?? 20,
                ['*'],
                'page',
                $validated['page'] ?? 1
            )
            ->withQueryString();

        return AttendanceRecordResource::collection($attendanceRecords);
    }

    /**
     * ログインユーザーの勤怠記録を新規登録する。
     *
     * @param  StoreAttendanceRecordRequest  $request  検証済みの勤怠情報
     * @return JsonResponse 登録された勤怠記録
     */
    public function store(StoreAttendanceRecordRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $attendanceRecord = $request->user()
            ->attendanceRecords()
            ->create($validated);

        $attendanceRecord->load([
            'user',
            'attendanceBreaks',
        ]);

        return (new AttendanceRecordResource($attendanceRecord))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * 指定された勤怠記録の詳細を取得する。
     *
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠記録
     * @return AttendanceRecordResource 勤怠記録の詳細
     */
    public function show(AttendanceRecord $attendanceRecord): AttendanceRecordResource
    {
        $attendanceRecord->load([
            'user',
            'attendanceBreaks',
            'attendanceRequests',
        ]);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * Update the specified resource in storage.
     */
    /**
     * 指定された勤怠記録を更新する。
     *
     * @param  UpdateAttendanceRecordRequest  $request  検証済みの更新情報
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠記録
     * @return AttendanceRecordResource 更新後の勤怠記録
     */
    public function update(
        UpdateAttendanceRecordRequest $request,
        AttendanceRecord $attendanceRecord
    ): AttendanceRecordResource {
        $this->authorize('update', $attendanceRecord);

        $validated = $request->validated();

        $attendanceRecord->update($validated);

        $attendanceRecord->load([
            'user',
            'attendanceBreaks',
        ]);

        return new AttendanceRecordResource($attendanceRecord);
    }

    /**
     * 指定された勤怠記録を削除する。
     *
     * @param  AttendanceRecord  $attendanceRecord  対象の勤怠記録
     * @return Response HTTPステータス204のレスポンス
     */
    public function destroy(AttendanceRecord $attendanceRecord): Response
    {
        $this->authorize('delete', $attendanceRecord);

        $attendanceRecord->delete();

        return response()->noContent();
    }
}
