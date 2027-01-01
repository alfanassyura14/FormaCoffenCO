<?php

namespace App\Services;

use App\Models\User;
use App\Support\Input;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Izin dan cuti: diajukan karyawan, disetujui atau ditolak admin. */
class LeaveService extends Service
{
    public const TYPES = ['tahunan', 'sakit', 'izin'];

    private const MAX_DAYS = 60;

    private const MAX_FILES = 3;

    /** Untuk semua lampiran bersama. Saat dikirim membesar sepertiga, jadi masih di bawah batas 8 MB yang umum di hosting. */
    private const MAX_BYTES = 5 * 1024 * 1024;

    private const COLS = 'l.*, (SELECT COUNT(*) FROM leave_files f WHERE f.leave_id=l.id) AS files';

    /** Admin melihat semua, yang lain hanya miliknya. Yang menunggu selalu di atas. */
    public function list(User $user): array
    {
        $order = " ORDER BY status='menunggu' DESC, id DESC LIMIT 200";

        return array_map(self::row(...), $user->isAdmin() ? $this->all('SELECT '.self::COLS.' FROM leaves l'.$order) : $this->all('SELECT '.self::COLS.' FROM leaves l WHERE user_id=?'.$order, $user->id));
    }

    public function show(int $id, User $user): array
    {
        $l = $this->get('SELECT * FROM leaves WHERE id=?', $id);
        if (! $l || (! $user->isAdmin() && $l['user_id'] !== $user->id)) {
            $this->fail('Leave request not found', 404);
        }

        return [...self::row($l), 'files' => $this->all('SELECT id, name, type, size FROM leave_files WHERE leave_id=? ORDER BY id', $id)];
    }

    /** Lampiran hanya bisa dibuka pengaju dan admin. */
    public function file(int $id, int $file, User $user): array
    {
        $this->show($id, $user);

        return $this->get('SELECT name, type, data FROM leave_files WHERE id=? AND leave_id=?', $file, $id) ?? $this->fail('File not found', 404);
    }

    public function waiting(): int
    {
        return $this->sum("SELECT COUNT(*) AS v FROM leaves WHERE status='menunggu'");
    }

    /** Pengajuan dari admin langsung disetujui. */
    public function request(array $b, User $user): array
    {
        [$from, $to] = [Input::date($b['date_from'] ?? null, 'First day'), Input::date($b['date_to'] ?? null, 'Last day')];
        $v = ['type' => Input::oneOf($b['type'] ?? null, self::TYPES, 'Leave type'), 'date_from' => $from, 'date_to' => $to, 'reason' => Input::text($b['reason'] ?? null, 'Reason', required: true)];
        if ($to < $from) {
            $this->fail('The last day is before the first day');
        }
        if (self::days($v) > self::MAX_DAYS) {
            $this->fail('One request can cover at most '.self::MAX_DAYS.' days');
        }
        if ($from < now()->subDays(30)->format('Y-m-d')) {
            $this->fail('The first day is too long ago');
        }

        $files = $this->files($b['files'] ?? []);

        return $this->tx(function () use ($v, $files, $user) {
            if ($this->get("SELECT 1 FROM leaves WHERE user_id=? AND status IN ('menunggu','disetujui') AND date_from<=? AND date_to>=?", $user->id, $v['date_to'], $v['date_from'])) {
                $this->fail('You already have a leave request on these dates', 409);
            }
            $id = DB::table('leaves')->insertGetId([...$v, 'user_id' => $user->id, 'requested_by' => $user->name, 'requested_at' => $this->now()]);
            foreach ($files as $f) {
                DB::table('leave_files')->insert(['leave_id' => $id, ...$f]);
            }

            return $user->isAdmin() ? $this->decide($id, 'disetujui', $user) : $this->show($id, $user);
        });
    }

    public function approve(int $id, User $admin): array
    {
        return $this->tx(fn () => $this->decide($id, 'disetujui', $admin));
    }

    public function reject(int $id, array $b, User $admin): array
    {
        return $this->tx(fn () => $this->decide($id, 'ditolak', $admin, Input::text($b['note'] ?? null, 'Reason', required: true)));
    }

    /** Karyawan bisa membatalkan selama masih menunggu; admin juga bisa membatalkan yang sudah disetujui. */
    public function cancel(int $id, User $user): array
    {
        return $this->tx(function () use ($id, $user) {
            $l = $this->show($id, $user);
            if ($l['status'] !== 'menunggu' && ! ($user->isAdmin() && $l['status'] === 'disetujui')) {
                $this->fail('This leave request can no longer be cancelled', 409);
            }
            DB::table('leaves')->where('id', $id)->update(['status' => 'batal', 'decided_by' => $user->name, 'decided_at' => $this->now()]);

            return $this->show($id, $user);
        });
    }

    private function decide(int $id, string $status, User $admin, string $note = ''): array
    {
        if (! $admin->isAdmin()) {
            $this->fail('Only an admin can approve or reject leave', 403);
        }
        if ($this->show($id, $admin)['status'] !== 'menunggu') {
            $this->fail('This leave request has already been decided', 409);
        }
        DB::table('leaves')->where('id', $id)->update(['status' => $status, 'decided_by' => $admin->name, 'decided_at' => $this->now(), 'note' => $note]);

        return $this->show($id, $admin);
    }

    /** @return list<array{name: string, type: string, size: int, data: string}> */
    private function files(mixed $list): array
    {
        $list = Input::list($list);
        if (count($list) > self::MAX_FILES) {
            $this->fail('Attach at most '.self::MAX_FILES.' files');
        }
        $files = array_map(function ($f) {
            $data = is_array($f) && is_string($f['data'] ?? null) ? (string) base64_decode(preg_replace('/^data:[^,]*,/', '', $f['data']), true) : '';
            // Jenis file dibaca dari isinya, bukan dari nama atau header.
            [$type, $ext] = match (true) {
                $data === '' => $this->fail('The file is empty or could not be read'),
                str_starts_with($data, "\xFF\xD8\xFF") => ['image/jpeg', 'jpg'],
                str_starts_with($data, "\x89PNG") => ['image/png', 'png'],
                str_starts_with($data, 'RIFF') && substr($data, 8, 4) === 'WEBP' => ['image/webp', 'webp'],
                str_starts_with($data, '%PDF-') => ['application/pdf', 'pdf'],
                default => $this->fail('Attachments must be JPG, PNG, WebP, or PDF'),
            };
            $name = is_string($f['name'] ?? null) ? mb_scrub($f['name']) : '';
            $name = mb_trim(preg_replace(['/\.[^.]*$/u', '#[\x00-\x1F\x7F/\\\\]#u'], '', $name));

            return ['name' => (mb_substr($name, 0, 90) ?: 'file').'.'.$ext, 'type' => $type, 'size' => strlen($data), 'data' => $data];
        }, $list);
        if (array_sum(array_column($files, 'size')) > self::MAX_BYTES) {
            $this->fail('The attachments are larger than 5 MB in total', 413);
        }

        return $files;
    }

    private static function days(array $l): int
    {
        return (int) round(Carbon::parse($l['date_from'])->diffInDays(Carbon::parse($l['date_to']))) + 1;
    }

    private static function row(array $l): array
    {
        return [...$l, 'days' => self::days($l)];
    }
}
