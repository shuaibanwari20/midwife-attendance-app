<?php

namespace App\Support;

use App\Models\Attendance;
use App\Models\Midwife;
use Illuminate\Support\Carbon;

/**
 * Repeat-offender alert (his pick, feature 3 of the 2026-11-29 list):
 * midwives whose CURRENT Kabul month (up to today) holds at least
 * ABSENT_LIMIT final absences or LATE_LIMIT late arrivals, counted with
 * exactly the same dayStatus rules as the monthly report — Fridays,
 * public holidays, approved leaves and pre-registration days never
 * count, and today counts as absent only once the window has closed
 * (dayStatus returns 'pending' before that).
 */
class RepeatAlerts
{
    public const ABSENT_LIMIT = 3;

    public const LATE_LIMIT = 4;

    /**
     * @return array<int, array{midwife: Midwife, absent: int, late: int}>
     */
    public static function offenders(): array
    {
        $start = AttendanceService::now()->startOfMonth();
        $today = AttendanceService::now()->startOfDay();

        $attendances = Attendance::whereDate('attendance_date', '>=', $start->toDateString())
            ->whereDate('attendance_date', '<=', $today->toDateString())
            ->get()
            ->keyBy(fn ($a) => $a->midwife_id.'|'.Carbon::parse($a->attendance_date)->toDateString());

        $out = [];
        foreach (Midwife::with('cluster')->orderBy('code')->get() as $midwife) {
            $absent = 0;
            $late = 0;
            for ($day = $start->copy(); $day->lessThanOrEqualTo($today); $day->addDay()) {
                $status = AttendanceService::dayStatus(
                    $midwife,
                    $day->copy(),
                    $attendances->get($midwife->id.'|'.$day->toDateString())
                );
                if ($status === 'absent') {
                    $absent++;
                } elseif ($status === 'late') {
                    $late++;
                }
            }
            if ($absent >= self::ABSENT_LIMIT || $late >= self::LATE_LIMIT) {
                $out[] = ['midwife' => $midwife, 'absent' => $absent, 'late' => $late];
            }
        }

        usort($out, fn ($a, $b) => ($b['absent'] <=> $a['absent']) ?: ($b['late'] <=> $a['late']));

        return $out;
    }
}
