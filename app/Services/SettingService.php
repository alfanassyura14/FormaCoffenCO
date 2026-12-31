<?php

namespace App\Services;

use App\Support\Input;
use Illuminate\Support\Facades\DB;

class SettingService extends Service
{
    public function settings(): array
    {
        $s = DB::table('settings')->pluck('value', 'key')->all();

        return ['wifi_name' => '', 'wifi_password' => '', 'place_lat' => '', 'place_lng' => '', 'place_radius' => '100', ...$s, 'tax_rate' => (float) ($s['tax_rate'] ?? 0)];
    }

    public function save(array $b): array
    {
        $values = [
            'name' => Input::text($b['name'] ?? null, 'Café name', required: true, max: 60),
            'address' => Input::text($b['address'] ?? null, 'Address'),
            'footer' => Input::text($b['footer'] ?? null, 'Receipt closing message'),
            'wifi_name' => Input::text($b['wifi_name'] ?? null, 'WiFi name', max: 60),
            'wifi_password' => Input::text($b['wifi_password'] ?? null, 'WiFi password', max: 63),
            'tax_rate' => (string) Input::num($b['tax_rate'] ?? null, 'Tax', 0, 100),
        ];
        // Lokasi untuk absen. Halaman lama yang belum mengirimnya tidak menghapus lokasi yang sudah ada.
        if (array_key_exists('place_lat', $b)) {
            $empty = $b['place_lat'] === null && ($b['place_lng'] ?? null) === null;
            $values['place_lat'] = $empty ? '' : (string) Input::num($b['place_lat'], 'Latitude', -90, 90);
            $values['place_lng'] = $empty ? '' : (string) Input::num($b['place_lng'] ?? null, 'Longitude', -180, 180);
            $values['place_radius'] = (string) Input::int($b['place_radius'] ?? null, 'Distance limit', 20, 2000);
        }
        $this->tx(function () use ($values) {
            foreach ($values as $key => $value) {
                DB::table('settings')->updateOrInsert(compact('key'), compact('value'));
            }
        });

        return $this->settings();
    }
}
