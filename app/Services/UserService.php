<?php

namespace App\Services;

use App\Http\Middleware\EndOldSession;
use App\Models\User;
use App\Support\Input;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class UserService extends Service
{
    private const MAX_FAILS = 5;

    private const WAIT_SECONDS = 60;

    public function needsSetup(): bool
    {
        return ! User::query()->exists();
    }

    public function list(): array
    {
        return User::where('deleted', false)->orderByDesc('active')->orderBy('name')->get()->map(fn (User $u) => [...$u->summary(), 'active' => (int) $u->active])->all();
    }

    public function save(?int $id, array $b): array
    {
        return $this->tx(function () use ($id, $b) {
            $v = [
                'username' => self::username($b['username'] ?? null),
                'name' => Input::text($b['name'] ?? null, 'Name', required: true, max: 60),
                'role' => Input::oneOf($b['role'] ?? null, ['admin', 'kasir'], 'Role'),
                'active' => ($b['active'] ?? true) !== false,
            ];
            if (array_key_exists('menus', $b) && $v['role'] === 'kasir') {
                $v['menus'] = self::menus($b['menus']);
            }
            if (User::where('username', $v['username'])->where('id', '<>', $id ?? 0)->exists()) {
                $this->fail('This username is already taken');
            }
            if (! $id) {
                return ['id' => User::create([...$v, 'password' => self::password($b['password'] ?? null)])->id];
            }
            $user = $this->user($id);
            if (($v['role'] !== 'admin' || ! $v['active'])) {
                $this->needsOtherAdmin($id);
            }
            if ($changed = ($b['password'] ?? '') !== '') {
                $v['password'] = self::password($b['password']);
            }
            $user->update($v);
            if ($changed || ! $v['active']) {
                $this->endSessions($id);
            }

            return ['id' => $id];
        });
    }

    /** Hanya ditandai terhapus: riwayat shift dan transaksinya tetap ada, username-nya bisa dipakai lagi. */
    public function delete(int $id, User $by): void
    {
        $this->tx(function () use ($id, $by) {
            $user = $this->user($id);
            if ($id === $by->id) {
                $this->fail('You cannot delete the account you are using', 409);
            }
            $this->needsOtherAdmin($id);
            if (($this->currentShift()['user_id'] ?? null) === $id) {
                $this->fail("{$user->name}'s shift is still open. Close it before deleting the account.", 409);
            }
            // Tanda # tidak boleh ada di username biasa, jadi tidak mungkin bentrok.
            $user->forceFill(['username' => '#'.$id, 'active' => false, 'deleted' => true])->save();
            // Data wajah tidak disimpan lebih lama dari akunnya.
            DB::table('faces')->where('user_id', $id)->delete();
            DB::table('schedules')->where('user_id', $id)->where('date', '>=', $this->today())->delete();
            DB::table('leaves')->where(['user_id' => $id, 'status' => 'menunggu'])->update(['status' => 'batal', 'decided_by' => $by->name, 'decided_at' => $this->now()]);
            $this->endSessions($id);
        });
    }

    /** @return list<string> */
    private static function menus(mixed $list): array
    {
        $list = array_map(fn ($m) => Input::oneOf($m, User::MENUS, 'Menu'), Input::list($list));

        return array_values(array_intersect(User::MENUS, $list)) ?: (new self)->fail('Select at least one menu for this account');
    }

    private function user(int $id): User
    {
        return User::where('deleted', false)->find($id) ?? $this->fail('User not found', 404);
    }

    private function needsOtherAdmin(int $id): void
    {
        if (! User::where(['role' => 'admin', 'active' => true])->where('id', '<>', $id)->exists()) {
            $this->fail('There must be at least one active admin');
        }
    }

    /** Akun admin pertama. */
    public function setup(array $b): User
    {
        $this->tx(function () use ($b) {
            if (! $this->needsSetup()) {
                $this->fail('The admin account already exists', 409);
            }
            $this->save(null, [...$b, 'role' => 'admin', 'active' => true]);
        });

        return $this->login($b);
    }

    public function login(array $b): User
    {
        $username = mb_substr(mb_strtolower(is_string($b['username'] ?? null) ? mb_trim($b['username']) : ''), 0, 30);
        $password = is_string($b['password'] ?? null) ? $b['password'] : '';
        $key = 'masuk:'.sha1($username);
        if (RateLimiter::tooManyAttempts($key, self::MAX_FAILS)) {
            $this->fail('Too many attempts. Try again in '.RateLimiter::availableIn($key).' seconds.', 429);
        }
        if (! Auth::attempt(['username' => $username, 'password' => $password, 'active' => true])) {
            RateLimiter::hit($key, self::WAIT_SECONDS);
            $this->fail('Wrong username or password', 401);
        }
        RateLimiter::clear($key);
        session()->regenerate();
        EndOldSession::start();

        return Auth::user();
    }

    public function changePassword(User $user, array $b): void
    {
        if (! is_string($b['old'] ?? null) || ! Hash::check($b['old'], $user->password)) {
            $this->fail('The current password is wrong');
        }
        $user->update(['password' => self::password($b['password'] ?? null)]);
        $this->endSessions($user->id, except: session()->getId());
    }

    /** Untuk admin yang lupa password. */
    public function resetPassword(string $username, string $password): void
    {
        $user = User::firstWhere('username', self::username($username)) ?? $this->fail('User not found');
        $user->update(['password' => self::password($password), 'active' => true]);
        $this->endSessions($user->id);
    }

    private function endSessions(int $userId, ?string $except = null): void
    {
        DB::table('sessions')->where('user_id', $userId)->when($except, fn ($q) => $q->where('id', '<>', $except))->delete();
    }

    private static function username(mixed $v): string
    {
        $s = strtolower(Input::text($v, 'Username', required: true, max: 30));

        return preg_match('/^[a-z0-9._-]{3,}$/D', $s) ? $s : (new self)->fail('The username needs at least 3 characters: letters, digits, dots, or dashes');
    }

    /** bcrypt hanya membaca 72 byte pertama, jadi yang lebih panjang ditolak. */
    private static function password(mixed $v): string
    {
        return match (true) {
            ! is_string($v) || mb_strlen($v) < 8 => (new self)->fail('The password needs at least 8 characters'),
            strlen($v) > 72 => (new self)->fail('The password can have at most 72 characters'),
            default => $v,
        };
    }
}
