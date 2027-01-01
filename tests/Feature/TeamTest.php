<?php

namespace Tests\Feature;

use App\Exceptions\UserError;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\LeaveService;
use App\Services\ScheduleService;
use App\Services\SettingService;
use App\Services\UserService;
use Closure;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TeamTest extends TestCase
{
    private const CAFE = [-6.2, 106.8];

    private User $dina;

    private User $raka;

    private User $bos;

    private AttendanceService $absen;

    private ScheduleService $jadwal;

    private LeaveService $cuti;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-01-07 07:55:00'); // Rabu
        foreach (['dina' => 'kasir', 'raka' => 'kasir', 'bos' => 'admin'] as $name => $role) {
            $this->$name = User::create(['username' => $name, 'name' => ucfirst($name), 'role' => $role, 'password' => 'x', 'active' => true]);
        }
        [$this->absen, $this->jadwal, $this->cuti] = [app(AttendanceService::class), app(ScheduleService::class), app(LeaveService::class)];
    }

    private function place(): void
    {
        app(SettingService::class)->save(['name' => 'Forma', 'tax_rate' => 10, 'place_lat' => self::CAFE[0], 'place_lng' => self::CAFE[1], 'place_radius' => 100]);
    }

    /** Wajah tiruan: arah sumbu yang berbeda berarti orang yang berbeda. */
    private static function face(int $who, float $noise = 0): array
    {
        $v = array_fill(0, 128, 0.0);
        $v[$who] = 1.0;
        $v[100] = $noise;

        return $v;
    }

    private static function scan(string $kind, int $who, array $more = []): array
    {
        return ['kind' => $kind, 'faces' => [self::face($who, 0.1), self::face($who, 0.2)], 'photo' => 'data:image/jpeg;base64,'.base64_encode("\xFF\xD8\xFFfoto"), 'lat' => self::CAFE[0], 'lng' => self::CAFE[1], 'accuracy' => 20, ...$more];
    }

    /** Jadwalkan dengan shift baru berjam segini; tanpa jam berarti dikosongkan. */
    private function plan(User $u, array $dates, ?string $start, string $end = '16:00'): void
    {
        $id = $start ? DB::table('work_shifts')->insertGetId(['name' => "S$start", 'start' => $start, 'end' => $end]) : null;
        $this->jadwal->save(['user_id' => $u->id, 'dates' => $dates, 'shift_id' => $id]);
    }

    private function refuses(string $pattern, Closure $fn): void
    {
        try {
            $fn();
        } catch (UserError $e) {
            $this->assertMatchesRegularExpression($pattern, $e->getMessage());

            return;
        }
        $this->fail("Seharusnya ditolak: $pattern");
    }

    public function test_absen_memeriksa_wajah_dan_lokasi(): void
    {
        $in = fn (array $more = [], int $who = 1) => $this->absen->clock(self::scan('in', $who, $more), $this->dina);
        $this->refuses('/location is not set/', $in);
        $this->place();
        $this->refuses('/not registered/', $in);
        $this->absen->register($this->dina->id, ['faces' => [self::face(1), self::face(1, 0.1)]], $this->bos);
        // Satu wajah tidak bisa dipakai dua akun, dan satu pendaftaran harus orang yang sama.
        $this->refuses("/same as Dina's/", fn () => $this->absen->register($this->raka->id, ['faces' => [self::face(1), self::face(1)]], $this->bos));
        $this->refuses('/same person/', fn () => $this->absen->register($this->raka->id, ['faces' => [self::face(2), self::face(3)]], $this->bos));

        $this->refuses('/does not match/', fn () => $in([], 2));
        $this->refuses('/could not be read/', fn () => $in(['faces' => [[1, 2, 3], self::face(1)]]));
        $this->refuses('/could not be read/', fn () => $in(['faces' => [self::face(1)]]));
        $this->refuses('/photo/', fn () => $in(['photo' => 'data:image/jpeg;base64,'.base64_encode('<svg>')]));
        $this->refuses('/You are 1\.11\d m/', fn () => $in(['lat' => self::CAFE[0] + 0.01]));
        $this->refuses('/too weak/', fn () => $in(['accuracy' => 400]));
        $this->refuses('/Location/', fn () => $in(['lat' => null]));
        $this->refuses('/not clocked in/', fn () => $this->absen->clock(self::scan('out', 1), $this->dina));
        $this->assertSame(0, DB::table('attendances')->count());

        $this->plan($this->dina, ['2026-01-07'], '08:00');
        $this->travelTo('2026-01-07 08:12:30');
        $row = $in(['lat' => self::CAFE[0] + 0.0005]); // sekitar 56 meter
        $this->assertSame([12, 'telat', 56], [$row['late'], $row['status'], $row['in_distance']]);
        $this->refuses('/already clocked in/', $in);
        $this->assertSame("\xFF\xD8\xFFfoto", $this->absen->photo($row['id'], 'in'));
        // Jadwal yang diubah belakangan tidak mengubah riwayat.
        $this->plan($this->dina, ['2026-01-07'], '09:00', '17:00');
        $this->travelTo('2026-01-07 16:05:00');
        $row = $this->absen->clock(self::scan('out', 1), $this->dina);
        $this->assertSame(['2026-01-07T16:05:00', 12], [$row['out_at'], $row['late']]);
        $this->refuses('/in and out today/', $in);

        // Foto lama dihapus sendiri, catatannya tetap ada.
        $this->travelTo('2026-05-01 08:00:00');
        $in();
        $this->refuses('/Photo not found/', fn () => $this->absen->photo($row['id'], 'in'));
        $this->assertSame(2, DB::table('attendances')->count());
    }

    public function test_absen_lewat_tengah_malam_dan_lupa_pulang(): void
    {
        $this->place();
        $this->absen->register($this->dina->id, ['faces' => [self::face(1), self::face(1)]], $this->bos);
        $this->plan($this->dina, ['2026-01-07'], '18:00', '02:00');
        $this->travelTo('2026-01-07 17:58:00');
        $this->assertSame('tepat', $this->absen->clock(self::scan('in', 1), $this->dina)['status']);
        $this->travelTo('2026-01-08 02:03:00');
        $this->assertSame('2026-01-07', $this->absen->clock(self::scan('out', 1), $this->dina)['date']);

        $this->travelTo('2026-01-08 09:00:00');
        $this->absen->clock(self::scan('in', 1), $this->dina);
        $this->travelTo('2026-01-09 09:00:00');
        $this->assertNull($this->absen->mine($this->dina)['open']);
        $this->absen->clock(self::scan('in', 1), $this->dina);
        $this->assertSame(['tepat', 'lupa', 'tepat'], array_column($this->absen->mine($this->dina)['recent'], 'status'));
    }

    public function test_jadwal_dan_daftar_kehadiran(): void
    {
        $save = fn (User $u, array $dates, ?string $start = '08:00') => $this->plan($u, $dates, $start);
        $save($this->dina, ['2026-01-05', '2026-01-06', '2026-01-07']);
        $save($this->raka, ['2026-01-06']);
        $save($this->dina, ['2026-01-06'], null);
        foreach ([['shift_id' => 999], ['shift_id' => 'x'], ['dates' => []], ['dates' => ['2026-13-01']], ['user_id' => 999]] as $bad) {
            $this->refuses('/./', fn () => $this->jadwal->save(['user_id' => $this->dina->id, 'dates' => ['2026-01-07'], 'off' => ! isset($bad['shift_id']), ...$bad]));
        }
        $week = $this->jadwal->show('2026-01-11');
        $this->assertSame('2026-01-05', $week['from']);
        $this->assertCount(3, $week['rows']);

        $status = fn () => array_column($this->absen->team('2026-01-05', '2026-01-08'), 'status', 'date');
        $this->assertSame(['2026-01-07' => 'nanti', '2026-01-06' => 'absen', '2026-01-05' => 'absen'], $status());
        $this->travelTo('2026-01-07 08:30:00');
        $this->assertSame('belum', $status()['2026-01-07']);

        // Cuti yang disetujui dilewati saat menyalin, dan tidak bisa dijadwalkan.
        $this->cuti->request(['type' => 'izin', 'date_from' => '2026-01-07', 'date_to' => '2026-01-07', 'reason' => 'x'], $this->dina);
        $this->assertSame([], $this->jadwal->show('2026-01-07')['leaves']);
        $this->cuti->approve($this->cuti->list($this->bos)[0]['id'], $this->bos);
        $this->assertSame('cuti', $status()['2026-01-07']);
        $this->refuses('/on leave/', fn () => $save($this->dina, ['2026-01-07']));
        $save($this->dina, ['2026-01-12'], '10:00');
        $this->cuti->request(['type' => 'izin', 'date_from' => '2026-01-13', 'date_to' => '2026-01-13', 'reason' => 'x'], $this->bos);
        $this->assertSame(['n' => 2], $this->jadwal->copy('2026-01-14'));
        $rows = $this->jadwal->show('2026-01-14')['rows'];
        $this->assertSame(['2026-01-12' => '10:00', '2026-01-13' => '08:00', '2026-01-14' => '08:00'], collect($rows)->sortBy('date')->pluck('start', 'date')->all());
        $this->assertSame(['n' => 0], $this->jadwal->copy('2026-01-14'));
    }

    public function test_shift_dan_libur(): void
    {
        $two = [['name' => 'Shift 1', 'start' => '07:00', 'end' => '15:00'], ['name' => 'Shift 2', 'start' => '15:00', 'end' => '23:00']];
        foreach ([[['name' => '', 'start' => '07:00', 'end' => '15:00']], [['name' => 'A', 'start' => '25:00', 'end' => '15:00']], [['name' => 'A', 'start' => '07:00', 'end' => '07:00']], [$two[0], [...$two[1], 'name' => 'shift 1']], [['id' => 999, ...$two[0]]], 'x'] as $bad) {
            $this->refuses('/./', fn () => $this->jadwal->saveShifts($bad));
        }
        [$one, $second] = $this->jadwal->saveShifts($two);
        $row = fn (string $d) => collect($this->jadwal->show($d)['rows'])->firstWhere('date', $d);
        $this->jadwal->save(['user_id' => $this->dina->id, 'dates' => ['2026-01-06', '2026-01-08'], 'shift_id' => $one['id']]);
        $this->jadwal->save(['user_id' => $this->dina->id, 'dates' => ['2026-01-09'], 'shift_id' => $second['id']]);
        $this->jadwal->save(['user_id' => $this->dina->id, 'dates' => ['2026-01-05', '2026-01-07'], 'off' => true]);
        $this->assertSame(['Shift 1', '07:00', 0], [$row('2026-01-08')['note'], $row('2026-01-08')['start'], $row('2026-01-08')['off']]);
        $this->assertSame([1, null], [$row('2026-01-07')['off'], $row('2026-01-07')['start']]);
        // Libur tidak dihitung bolos.
        $this->assertSame(['2026-01-06' => 'absen'], array_column($this->absen->team('2026-01-05', '2026-01-07'), 'status', 'date'));
        $this->assertSame(1, $this->absen->mine($this->dina)['schedule']['off']);

        // Jam shift diubah dan Shift 2 dihapus: yang sudah lewat tetap, yang akan datang ikut.
        $this->jadwal->saveShifts([[...$one, 'start' => '08:00']]);
        $this->assertSame(['07:00', '08:00', '15:00'], [$row('2026-01-06')['start'], $row('2026-01-08')['start'], $row('2026-01-09')['start']]);
        $this->assertSame(['n' => 5], $this->jadwal->copy('2026-01-12'));
        $this->assertSame([1, '08:00', '15:00'], [$row('2026-01-12')['off'], $row('2026-01-13')['start'], $row('2026-01-16')['start']]);
        $this->jadwal->save(['user_id' => $this->dina->id, 'dates' => ['2026-01-07']]);
        $this->assertNull($row('2026-01-07'));
    }

    public function test_cuti_disetujui_atau_ditolak_admin(): void
    {
        $ask = fn (string $from, string $to, array $more = [], ?User $u = null) => $this->cuti->request(['type' => 'tahunan', 'date_from' => $from, 'date_to' => $to, 'reason' => 'mudik', ...$more], $u ?? $this->dina);
        foreach ([['2026-02-02', '2026-02-01', []], ['2026-02-01', '2026-06-01', []], ['2025-10-01', '2025-10-01', []], ['2026-02-01', '2026-02-01', ['reason' => ' ']], ['2026-02-01', '2026-02-01', ['type' => 'lain']]] as $bad) {
            $this->refuses('/./', fn () => $ask(...$bad));
        }
        $l = $ask('2026-02-01', '2026-02-03');
        $this->assertSame(['menunggu', 3], [$l['status'], $l['days']]);
        $this->refuses('/already have/', fn () => $ask('2026-02-03', '2026-02-05'));
        $ask('2026-02-03', '2026-02-05', [], $this->raka);
        $this->refuses('/Only an admin/', fn () => $this->cuti->approve($l['id'], $this->dina));
        $this->refuses('/not found/', fn () => $this->cuti->show($l['id'], $this->raka));
        $this->refuses('/not found/', fn () => $this->cuti->cancel($l['id'], $this->raka));
        $this->assertCount(1, $this->cuti->list($this->dina));
        $this->assertCount(2, $this->cuti->list($this->bos));

        $this->refuses('/Reason/', fn () => $this->cuti->reject($l['id'], [], $this->bos));
        $no = $this->cuti->reject($l['id'], ['note' => 'penuh'], $this->bos);
        $this->assertSame(['ditolak', 'penuh', 'Bos'], [$no['status'], $no['note'], $no['decided_by']]);
        $this->refuses('/already been decided/', fn () => $this->cuti->approve($l['id'], $this->bos));
        $l = $ask('2026-02-01', '2026-02-03');
        $this->cuti->approve($l['id'], $this->bos);
        $this->refuses('/no longer/', fn () => $this->cuti->cancel($l['id'], $this->dina));
        $this->assertSame('batal', $this->cuti->cancel($l['id'], $this->bos)['status']);
        $this->assertSame('batal', $this->cuti->cancel($ask('2026-02-01', '2026-02-03')['id'], $this->dina)['status']);
        $this->assertSame('disetujui', $ask('2026-02-01', '2026-02-01', [], $this->bos)['status']);
    }

    public function test_lampiran_cuti(): void
    {
        $n = 0;
        $ask = function (mixed $files) use (&$n) {
            $day = now()->addDays(++$n)->format('Y-m-d');

            return $this->cuti->request(['type' => 'sakit', 'date_from' => $day, 'date_to' => $day, 'reason' => 'demam', 'files' => $files], $this->dina);
        };
        $file = fn (string $data, string $name = 'x.pdf') => ['name' => $name, 'data' => 'data:x/y;base64,'.base64_encode($data)];
        $jpg = "\xFF\xD8\xFFsurat";
        foreach (['x', ['x'], [['name' => 'a.pdf', 'data' => '%%%']], [$file('')], [$file('<svg onload=x>', 'a.jpg')], array_fill(0, 4, $file($jpg)), array_fill(0, 2, $file('%PDF-'.str_repeat('x', 2_700_000)))] as $bad) {
            $this->refuses('/./', fn () => $ask($bad));
        }
        $this->assertSame([0, 0], [DB::table('leaves')->count(), DB::table('leave_files')->count()]);

        $l = $ask([$file($jpg, "../surat\n \"dokter\".html"), $file('%PDF-1.4 isi', 'Hasil lab é.pdf')]);
        $this->assertSame([['..surat "dokter".jpg', 'image/jpeg', 8], ['Hasil lab é.pdf', 'application/pdf', 12]], array_map(fn ($f) => [$f['name'], $f['type'], $f['size']], $l['files']));
        $this->assertSame([2], array_column($this->cuti->list($this->bos), 'files'));
        $this->assertSame([], $ask([])['files']);

        $url = "/api/leaves/{$l['id']}/files/";
        foreach ([$this->dina, $this->bos] as $u) {
            $r = $this->actingAs($u)->get($url.$l['files'][1]['id'])->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertSame('%PDF-1.4 isi', $r->getContent());
            $this->actingAs($u)->get($url.$l['files'][0]['id'])->assertOk();
        }
        // Karyawan lain tidak bisa membukanya, dan id file harus milik pengajuan itu.
        $this->actingAs($this->raka)->get($url.$l['files'][0]['id'])->assertNotFound();
        $this->actingAs($this->bos)->get('/api/leaves/'.($l['id'] + 1).'/files/'.$l['files'][0]['id'])->assertNotFound();
    }

    public function test_menghapus_akun_menghapus_data_wajah(): void
    {
        $this->absen->register($this->dina->id, ['faces' => [self::face(1), self::face(1)]], $this->bos);
        $this->assertNotNull(collect($this->absen->people())->firstWhere('name', 'Dina')['at']);
        app(UserService::class)->delete($this->dina->id, $this->bos);
        $this->assertSame(0, DB::table('faces')->count());
    }
}
