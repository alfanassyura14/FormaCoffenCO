<?php

namespace App\Services;

use App\Exceptions\UserError;
use App\Models\User;
use App\Support\Input;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Absen dengan wajah dan GPS. Perangkat mengubah wajah menjadi 128 angka; pencocokan dan jarak dihitung di sini. */
class AttendanceService extends Service
{
    /** Jarak terbesar antara dua wajah yang masih dianggap orang yang sama. */
    private const SAME_FACE = 0.5;

    /** GPS yang lebih meleset dari ini (meter) ditolak. */
    private const MAX_ACCURACY = 150;

    /** Absen masuk yang lebih lama dari ini dianggap lupa absen pulang. */
    private const MAX_HOURS = 18;

    private const PHOTO_DAYS = 90;

    private const MAX_PHOTO = 200 * 1024;

    private const COLS = 'id, user_id, name, date, start, end, in_at, in_distance, out_at, out_distance';

    public function __construct(private SettingService $settings) {}

    public function mine(User $user): array
    {
        $today = $this->today();

        return [
            'open' => $this->open($user),
            'today' => $this->get('SELECT '.self::COLS.' FROM attendances WHERE user_id=? AND date=?', $user->id, $today),
            'schedule' => $this->schedule($user->id, $today),
            'leave' => (bool) $this->onLeave($user->id, $today),
            'face' => DB::table('faces')->where('user_id', $user->id)->exists(),
            'place' => $this->settings->settings()['place_lat'] !== '',
            'recent' => array_map(self::row(...), $this->all('SELECT '.self::COLS.' FROM attendances WHERE user_id=? ORDER BY date DESC LIMIT 31', $user->id)),
        ];
    }

    public function clock(array $b, User $user): array
    {
        $kind = Input::oneOf($b['kind'] ?? null, ['in', 'out'], 'Attendance');
        $faces = self::faces($b['faces'] ?? null);
        $photo = $this->photoData($b['photo'] ?? null);
        $distance = $this->distance($b);
        $known = DB::table('faces')->where('user_id', $user->id)->value('data') ?? $this->fail('Your face is not registered yet. Ask an admin to register it.', 409);
        $score = self::compare($faces, json_decode($known, true));
        if ($score > self::SAME_FACE) {
            $this->fail('The face does not match this account', 403);
        }

        return $this->tx(function () use ($kind, $user, $photo, $distance, $score) {
            $at = $this->now();
            $open = $this->open($user);
            if ($kind === 'out') {
                $id = $open['id'] ?? $this->fail('You have not clocked in yet', 409);
                DB::table('attendances')->where('id', $id)->update(['out_at' => $at, 'out_distance' => $distance, 'out_score' => $score]);
            } else {
                if ($open) {
                    $this->fail('You are already clocked in', 409);
                }
                $today = $this->today();
                if ($this->get('SELECT 1 FROM attendances WHERE user_id=? AND date=?', $user->id, $today)) {
                    $this->fail('You have already clocked in and out today', 409);
                }
                $s = $this->schedule($user->id, $today);
                $id = DB::table('attendances')->insertGetId([
                    'user_id' => $user->id, 'name' => $user->name, 'date' => $today, 'start' => $s['start'] ?? null, 'end' => $s['end'] ?? null,
                    'in_at' => $at, 'in_distance' => $distance, 'in_score' => $score,
                ]);
            }
            DB::table('attendance_photos')->insert(['attendance_id' => $id, 'kind' => $kind, 'at' => $at, 'data' => $photo]);
            DB::table('attendance_photos')->where('at', '<', now()->subDays(self::PHOTO_DAYS)->format('Y-m-d\TH:i:s'))->delete();

            return self::row($this->get('SELECT '.self::COLS.' FROM attendances WHERE id=?', $id));
        });
    }

    /** Untuk admin: yang absen, ditambah yang terjadwal tetapi belum datang. */
    public function team(mixed $from, mixed $to): array
    {
        [$from, $to] = [Input::date($from), Input::date($to)];
        $rows = array_map(self::row(...), $this->all('SELECT '.self::COLS.', (SELECT GROUP_CONCAT(kind) FROM attendance_photos p WHERE p.attendance_id=a.id) AS photos FROM attendances a WHERE date BETWEEN ? AND ?', $from, $to));
        $missing = $this->all("SELECT s.user_id, u.name, s.date, s.start, s.end,
                EXISTS (SELECT 1 FROM leaves l WHERE l.user_id=s.user_id AND l.status='disetujui' AND s.date BETWEEN l.date_from AND l.date_to) AS on_leave
            FROM schedules s JOIN users u ON u.id=s.user_id
            WHERE u.deleted=0 AND s.off=0 AND s.date BETWEEN ? AND ? AND NOT EXISTS (SELECT 1 FROM attendances a WHERE a.user_id=s.user_id AND a.date=s.date)", $from, min($to, $this->today()));
        foreach ($missing as $m) {
            [, $end] = self::hours($m);
            $rows[] = [...$m, 'id' => null, 'in_at' => null, 'out_at' => null, 'photos' => null, 'status' => $m['on_leave'] ? 'cuti' : ($end->isPast() ? 'absen' : (self::hours($m)[0]->isPast() ? 'belum' : 'nanti')), 'late' => 0];
        }
        usort($rows, fn ($a, $b) => [$b['date'], $a['start'] ?? '99', $a['name']] <=> [$a['date'], $b['start'] ?? '99', $b['name']]);

        return $rows;
    }

    public function photo(int $id, string $kind): string
    {
        return DB::table('attendance_photos')->where(['attendance_id' => $id, 'kind' => $kind])->value('data') ?? $this->fail('Photo not found', 404);
    }

    // ---------- Pendaftaran wajah (admin) ----------

    public function people(): array
    {
        return $this->all('SELECT u.id, u.name, u.role, f.at, f.by FROM users u LEFT JOIN faces f ON f.user_id=u.id WHERE u.deleted=0 AND u.active=1 ORDER BY f.at IS NOT NULL, u.name');
    }

    public function register(int $userId, array $b, User $admin): void
    {
        $faces = self::faces($b['faces'] ?? null);
        foreach ($faces as $f) {
            if (self::compare([$f], [$faces[0]]) > self::SAME_FACE) {
                $this->fail('The photos do not look like the same person. Try again.');
            }
        }
        $this->tx(function () use ($userId, $faces, $admin) {
            User::where('deleted', false)->find($userId) ?? $this->fail('User not found', 404);
            foreach ($this->all('SELECT f.data, u.name FROM faces f JOIN users u ON u.id=f.user_id WHERE f.user_id<>?', $userId) as $other) {
                if (self::compare($faces, json_decode($other['data'], true)) <= self::SAME_FACE) {
                    $this->fail("This face looks the same as {$other['name']}'s", 409);
                }
            }
            DB::table('faces')->updateOrInsert(['user_id' => $userId], ['data' => json_encode($faces), 'at' => $this->now(), 'by' => $admin->name]);
        });
    }

    public function forget(int $userId): void
    {
        DB::table('faces')->where('user_id', $userId)->delete();
    }

    // ---------- Pembantu ----------

    private function open(User $user): ?array
    {
        return $this->get('SELECT '.self::COLS.' FROM attendances WHERE user_id=? AND out_at IS NULL AND in_at>=? ORDER BY id DESC LIMIT 1', $user->id, now()->subHours(self::MAX_HOURS)->format('Y-m-d\TH:i:s'));
    }

    private function schedule(int $userId, string $date): ?array
    {
        return $this->get('SELECT start, end, note, off FROM schedules WHERE user_id=? AND date=?', $userId, $date);
    }

    private function onLeave(int $userId, string $date): ?array
    {
        return $this->get("SELECT 1 FROM leaves WHERE user_id=? AND status='disetujui' AND ? BETWEEN date_from AND date_to", $userId, $date);
    }

    /** Jam mulai dan selesai; selesai yang lebih kecil berarti lewat tengah malam. @return array{Carbon, Carbon} */
    private static function hours(array $s): array
    {
        $start = Carbon::parse("{$s['date']} {$s['start']}");
        $end = Carbon::parse("{$s['date']} {$s['end']}");

        return [$start, $end <= $start ? $end->addDay() : $end];
    }

    private static function row(array $a): array
    {
        $late = $a['start'] ? max(0, (int) floor(self::hours($a)[0]->diffInMinutes(Carbon::parse($a['in_at']), false))) : 0;
        $stale = ! $a['out_at'] && Carbon::parse($a['in_at'])->diffInHours(now()) >= self::MAX_HOURS;

        return [...$a, 'late' => $late, 'status' => $stale ? 'lupa' : ($late ? 'telat' : 'tepat')];
    }

    /** @return list<list<float>> */
    private static function faces(mixed $v): array
    {
        $bad = 'The face could not be read. Try again.';
        $list = Input::list($v, $bad);
        if (count($list) < 2 || count($list) > 5) {
            throw new UserError($bad);
        }

        return array_map(function ($f) use ($bad) {
            $f = Input::list($f, $bad);

            return count($f) === 128 ? array_map(fn ($n) => round((float) Input::num($n, 'Face', -2, 2), 5), $f) : throw new UserError($bad);
        }, $list);
    }

    /** Rata-rata jarak tiap wajah ke contoh yang paling mirip. */
    private static function compare(array $faces, array $known): float
    {
        $gap = fn ($a, $b) => sqrt(array_sum(array_map(fn ($x, $y) => ($x - $y) ** 2, $a, $b)));

        return array_sum(array_map(fn ($f) => min(array_map(fn ($k) => $gap($f, $k), $known)), $faces)) / count($faces);
    }

    private function distance(array $b): int
    {
        $s = $this->settings->settings();
        if ($s['place_lat'] === '') {
            $this->fail('The café location is not set yet. Ask an admin to set it in Settings.', 409);
        }
        $lat = Input::num($b['lat'] ?? null, 'Location', -90, 90);
        $lng = Input::num($b['lng'] ?? null, 'Location', -180, 180);
        if (Input::num($b['accuracy'] ?? null, 'Location accuracy', 0, 1e8) > self::MAX_ACCURACY) {
            $this->fail('The GPS signal is too weak. Move closer to a window or outside, then try again.');
        }
        [$a, $c] = [deg2rad((float) $s['place_lat']), deg2rad($lat)];
        $h = sin(($c - $a) / 2) ** 2 + cos($a) * cos($c) * sin(deg2rad($lng - (float) $s['place_lng']) / 2) ** 2;
        $m = (int) round(2 * 6371000 * asin(min(1, sqrt($h))));
        if ($m > (int) $s['place_radius']) {
            $this->fail('You are '.number_format($m, 0, ',', '.')." m from the café. The limit is {$s['place_radius']} m.", 403);
        }

        return $m;
    }

    private function photoData(mixed $v): string
    {
        $data = is_string($v) && str_starts_with($v, 'data:image/jpeg;base64,') ? base64_decode(substr($v, 23), true) : false;

        return $data && strlen($data) <= self::MAX_PHOTO && str_starts_with($data, "\xFF\xD8\xFF") ? $data : $this->fail('The photo is not valid');
    }
}
