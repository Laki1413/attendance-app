<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

abstract class AttendanceTimeRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'new_clock_in' => ['required', 'date_format:H:i'],
            'new_clock_out' => ['required', 'date_format:H:i'],
            'new_break_in' => ['nullable', 'array'],
            'new_break_in.*' => ['nullable', 'date_format:H:i'],
            'new_break_out' => ['nullable', 'array'],
            'new_break_out.*' => ['nullable', 'date_format:H:i'],
            'comment' => ['required', 'string'],
        ];
    }

    /**
     * 勤怠修正時のバリデーションエラーメッセージを定義する。
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_clock_in.required' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_clock_in.date_format' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_clock_out.required' => '出勤時間もしくは退勤時間が不適切な値です',
            'new_clock_out.date_format' => '出勤時間もしくは退勤時間が不適切な値です',

            'new_break_in.*.date_format' => '休憩時間が不適切な値です',
            'new_break_out.*.date_format' => '休憩時間もしくは退勤時間が不適切な値です',

            'comment.required' => '備考を記入してください',
        ];
    }

    /**
     * 出勤・退勤時刻と休憩時刻の前後関係を検証する。
     *
     * @param  Validator  $validator  バリデーションインスタンス
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $errors = $validator->errors();

            // 出勤・退勤時刻が不正な場合は前後関係を検証しない
            if ($errors->has('new_clock_in') || $errors->has('new_clock_out')) {
                return;
            }

            $clockIn = $this->input('new_clock_in');
            $clockOut = $this->input('new_clock_out');

            // 出勤・退勤の前後関係
            if ($clockIn >= $clockOut) {
                $errors->add(
                    'new_clock_in',
                    '出勤時間もしくは退勤時間が不適切な値です'
                );

                return;
            }

            // 休憩情報の配列形式が不正な場合は検証しない
            if ($errors->has('new_break_in') || $errors->has('new_break_out')) {
                return;
            }

            $breakIns = $this->input('new_break_in') ?? [];
            $breakOuts = $this->input('new_break_out') ?? [];

            foreach ($breakIns as $index => $breakIn) {
                $breakOut = $breakOuts[$index] ?? null;

                // 時刻の形式が不正な休憩欄は検証しない
                if (
                    $errors->has("new_break_in.$index") ||
                    $errors->has("new_break_out.$index")
                ) {
                    continue;
                }

                // 休憩開始・終了が両方空欄の場合は検証しない
                if (blank($breakIn) && blank($breakOut)) {
                    continue;
                }

                // 休憩開始が未入力の場合
                if (blank($breakIn)) {
                    $errors->add(
                        "new_break_in.$index",
                        '休憩時間が不適切な値です'
                    );

                    continue;
                }

                // 休憩終了が未入力の場合
                if (blank($breakOut)) {
                    $errors->add(
                        "new_break_out.$index",
                        '休憩時間もしくは退勤時間が不適切な値です'
                    );

                    continue;
                }

                // 休憩開始が出勤より前、または退勤より後
                if ($breakIn < $clockIn || $breakIn > $clockOut) {
                    $errors->add(
                        "new_break_in.$index",
                        '休憩時間が不適切な値です'
                    );

                    continue;
                }

                // 休憩終了が退勤より後、または休憩開始以前
                if ($breakOut > $clockOut || $breakIn >= $breakOut) {
                    $errors->add(
                        "new_break_out.$index",
                        '休憩時間もしくは退勤時間が不適切な値です'
                    );
                }
            }
        });
    }
}
