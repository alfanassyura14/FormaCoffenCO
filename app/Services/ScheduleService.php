<?php

namespace App\Services;

use App\Models\User;
use App\Support\Input;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Jadwal kerja mingguan. Semua bisa melihat, hanya admin yang mengubah. */
class ScheduleService extends Service
{
    /** @return array{string, string} Senin sampai Minggu dari tanggal itu */
    private static function days(mixed $date): array
    {
        $d = Carbon::parse(Input::date($date))->startOfWeek(Carbon::MONDAY);

        return [$d->format('Y-m-d'), $d->addDays(6)->format('Y-m-d')];
    }

    /** Alasan cuti tidak ikut dikirim, karena jadwal dilihat semua orang. */
    public function show(mixed $date): array
    {
        [$from, $to] = self::days($date);

        return [
            'from' => $from,
            'shifts' => $this->shifts(),
            'people' => $this->all('SELECT id, name FROM users WHERE deleted=0 AND active=1 ORDER BY role, name'),
            'rows' => $this->all('SELECT user_id, date, shift_id, off, start, end, note FROM schedules WHERE date BETWEEN ? AND ?', $from, $to),
            'leaves' => $this->all("SELECT user_id, date_from, date_to FROM leaves WHERE status='disetujui' AND date_from<=? AND date_to>=?", $to, $from),
        ];
    }

    /** Isi satu atau beberapa hari dengan shift atau libur. Tanpa keduanya, jadwal hari itu dikosongkan. */
    public function save(array $b): void
    {
        $user = Input::int($b['user_id'] ?? null, 'Employee', 1);
        $dates = array_unique(array_map(fn ($d) => Input::date($d), Input::list($b['dates'] ?? null)));
        if (! $dates || count($dates) > 31) {
            $this->fail('Choose at least one day');
        }
        $off = ($b['off'] ?? false) === true;
        $shift = $off || ($b['shift_id'] ?? null) === null ? null : Input::int($b['shift_id'], 'Shift', 1);
        $this->tx(function () use ($user, $dates, $off, $shift) {
            User::where(['deleted' => false, 'active' => true])->find($user) ?? $this->fail('User not found', 404);
            $s = $shift ? $this->get('SELECT * FROM work_shifts WHERE id=?', $shift) ?? $this->fail('Shift not found', 404) : null;
            foreach ($dates as $date) {
                if (! $off && ! $s) {
                    DB::table('schedules')->where(['user_id' => $user, 'date' => $date])->delete();

                    continue;
                }
                if ($this->get("SELECT 1 FROM leaves WHERE user_id=? AND status='disetujui' AND ? BETWEEN date_from AND date_to", $user, $date)) {
                    $this->fail('This employee is on leave on '.Carbon::parse($date)->format('j M'), 409);
                }
                DB::table('schedules')->updateOrInsert(['user_id' => $user, 'date' => $date], ['shift_id' => $shift, 'off' => $off, 'start' => $s['start'] ?? null, 'end' => $s['end'] ?? null, 'note' => $s['name'] ?? '']);
            }
        });
    }

    public function shifts(): array
    {
        return $this->all('SELECT id, name, start, end FROM work_shifts ORDER BY id');
    }

    /** Simpan seluruh daftar shift. Jadwal hari ini dan seterusnya ikut berubah, yang sudah lewat tetap. */
    public function saveShifts(mixed $list): array
    {
        $rows = array_map(function ($r) {
            $v = ['name' => Input::text($r['name'] ?? null, 'Shift name', required: true, max: 20), 'start' => self::time($r['start'] ?? null), 'end' => self::time($r['end'] ?? null)];
            if ($v['start'] === $v['end']) {
                $this->fail("{$v['name']}: the start and end time are the same");
            }

            return [isset($r['id']) ? Input::int($r['id'], 'Shift', 1) : null, $v];
        }, Input::list($list));
        $names = array_map(fn ($r) => mb_strtolower($r[1]['name']), $rows);
        if (count($rows) > 12) {
            $this->fail('There can be at most 12 shifts');
        }
        if (count(array_unique($names)) < count($names)) {
            $this->fail('Two shifts have the same name');
        }

        return $this->tx(function () use ($rows) {
            $known = array_column($this->shifts(), 'id');
            $keep = array_filter(array_column($rows, 0));
            if (array_diff($keep, $known)) {
                $this->fail('Shift not found', 404);
            }
            // Jadwal yang memakai shift terhapus tetap menyimpan nama dan jamnya.
            DB::table('schedules')->whereIn('shift_id', array_diff($known, $keep))->update(['shift_id' => null]);
            DB::table('work_shifts')->whereNotIn('id', $keep)->delete();
            foreach ($rows as [$id, $v]) {
                if ($id) {
                    DB::table('work_shifts')->where('id', $id)->update($v);
                    DB::table('schedules')->where('shift_id', $id)->where('date', '>=', $this->today())->update(['note' => $v['name'], 'start' => $v['start'], 'end' => $v['end']]);
                } else {
                    DB::table('work_shifts')->insert($v);
                }
            }

            return $this->shifts();
        });
    }

    /** Salin minggu sebelumnya memakai jam shift yang sekarang. Hari yang sudah terisi atau sedang cuti dilewati. */
    public function copy(mixed $date): array
    {
        [$from] = self::days($date);
        $prev = Carbon::parse($from)->subWeek()->format('Y-m-d');
        $next = "DATE_FORMAT(DATE_ADD(s.date, INTERVAL 7 DAY), '%Y-%m-%d')";

        return ['n' => $this->tx(fn () => $this->run("INSERT INTO schedules (user_id, date, shift_id, off, start, end, note)
            SELECT s.user_id, $next, s.shift_id, s.off, COALESCE(w.start, s.start), COALESCE(w.end, s.end), COALESCE(w.name, s.note)
            FROM schedules s JOIN users u ON u.id=s.user_id LEFT JOIN work_shifts w ON w.id=s.shift_id
            WHERE u.deleted=0 AND u.active=1 AND s.date>=? AND s.date<?
            AND NOT EXISTS (SELECT 1 FROM (SELECT user_id, date FROM schedules) x WHERE x.user_id=s.user_id AND x.date=$next)
            AND NOT EXISTS (SELECT 1 FROM leaves l WHERE l.user_id=s.user_id AND l.status='disetujui' AND $next BETWEEN l.date_from AND l.date_to)", $prev, $from))];
    }

    private static function time(mixed $v): string
    {
        return is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $v) ? $v : (new self)->fail('The time is not valid');
    }
}
