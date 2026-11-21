<?php

namespace Database\Seeders;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class AttendanceRecordSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = User::whereIn('email', [
            'user1@example.com',
            'user2@example.com',
            'user3@example.com',
        ])->get()->keyBy('email');

        for ($monthsAgo = 5; $monthsAgo >= 0; $monthsAgo--) {
            $month = Carbon::today()
                ->subMonthsNoOverflow($monthsAgo)
                ->startOfMonth();

            $weekdays = collect();

            for ($date = $month->copy(); $date->month === $month->month; $date->addDay()) {
                if ($date->isWeekday()) {
                    $weekdays->push($date->copy());
                }
            }

            foreach ($users as $user) {
                if ($user->email === 'user1@example.com') {
                    $workdays = $weekdays->take($monthsAgo === 0 ? 17 : 15);
                } else {
                    $workdays = $weekdays->take(15);
                }

                foreach ($workdays->values() as $index => $date) {
                    $clockIn = '09:00:00';
                    $clockOut = '18:00:00';

                    if ($user->email === 'user1@example.com' && $monthsAgo === 0) {
                        if ($index >= 10 && $index <= 12) {
                            $clockOut = '20:00:00';
                        } elseif ($index >= 13 && $index <= 14) {
                            $clockIn = '09:30:00';
                        } elseif ($index === 15) {
                            $clockOut = '17:00:00';
                        } elseif ($index === 16) {
                            $clockIn = '08:00:00';
                            $clockOut = '21:00:00';
                        }
                    } elseif ($user->email !== 'user1@example.com') {
                        if ($index % 7 === 0) {
                            $clockIn = '09:15:00';
                        } elseif ($index % 9 === 0) {
                            $clockOut = '19:00:00';
                        }
                    }

                    $record = AttendanceRecord::firstOrCreate(
                        [
                            'user_id' => $user->id,
                            'date' => $date->toDateString(),
                        ],
                        [
                            'clock_in' => $clockIn,
                            'clock_out' => $clockOut,
                            'comment' => null,
                        ]
                    );

                    $record->attendanceBreaks()->firstOrCreate([
                        'break_in' => '12:00:00',
                        'break_out' => '13:00:00',
                    ]);
                }
            }
        }
    }
}
