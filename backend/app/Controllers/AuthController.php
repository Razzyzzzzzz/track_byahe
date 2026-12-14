<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Auth, Database, HttpException, RateLimiter, Request, Response};
use App\Models\User;
use App\Services\Notifier;

final class AuthController extends Controller
{
    public function csrf(Request $r, array $p): void
    {
        Response::ok(['csrf_token' => Auth::csrfToken(), 'user' => Auth::user()]);
    }

    public function register(Request $r, array $p): void
    {
        RateLimiter::guard('register:' . $r->ip(), 10, 3600);
        $d = $this->validate($r, [
            'name' => 'required|string|min:2|max:120',
            'email' => 'required|email|max:190',
            'phone' => 'nullable|phone',
            'password' => 'required|string|min:8|max:100',
            'role' => 'nullable|in:commuter,driver',
            'plate_no' => 'nullable|string|max:20',
            'vehicle_type' => 'nullable|in:jeep,tricycle,bus,van,etrike',
            'capacity' => 'nullable|int|between:1,80',
        ]);
        $email = strtolower($d['email']);
        if (User::byEmail($email)) throw new HttpException('That email is already registered.', 422, ['email' => ['Already registered.']]);
        $role = $d['role'] ?? 'commuter';
        if ($role === 'driver' && empty($d['plate_no'])) throw new HttpException('Plate number is required for drivers.', 422, ['plate_no' => ['Required for drivers.']]);
        $plate = isset($d['plate_no']) ? strtoupper(preg_replace('/\s+/', ' ', $d['plate_no'])) : null;
        if ($plate && Database::val('SELECT 1 FROM vehicles WHERE plate_no=?', [$plate])) {
            throw new HttpException('That plate number is already registered.', 422, ['plate_no' => ['Already registered.']]);
        }
        $id = Database::transaction(function () use ($d, $email, $role, $plate) {
            $uid = Database::insert('INSERT INTO users (name,email,phone,password_hash,role,status) VALUES (?,?,?,?,?,?)', [
                $d['name'], $email, $d['phone'] ?? null, Auth::hash($d['password']), $role, $role === 'driver' ? 'pending' : 'active',
            ]);
            if ($role === 'driver') {
                Database::insert('INSERT INTO vehicles (driver_id,plate_no,type,capacity,status) VALUES (?,?,?,?,?)',
                    [$uid, $plate, $d['vehicle_type'] ?? 'jeep', $d['capacity'] ?? 16, 'pending']);
            }
            return $uid;
        });
        if ($role === 'driver') Notifier::toAdmins('New driver application', "{$d['name']} ({$plate}) is waiting for approval.", 'driver_application');
        Auth::login(User::find($id));
        Response::created(['user' => User::find($id), 'csrf_token' => Auth::csrfToken()], 'Account created.');
    }

    public function login(Request $r, array $p): void
    {
        $d = $this->validate($r, ['email' => 'required|email', 'password' => 'required|string']);
        $email = strtolower($d['email']);
        $key = 'login:' . $r->ip() . ':' . $email;
        if (RateLimiter::count($key, 900) >= 5) throw new HttpException('Too many failed attempts. Try again in 15 minutes.', 429);
        $u = User::byEmail($email);
        if (!$u || !Auth::verify($d['password'], $u['password_hash'])) {
            RateLimiter::hit($key, 5, 900);
            throw new HttpException('Incorrect email or password.', 401);
        }
        if ($u['status'] === 'suspended') throw new HttpException('This account is suspended. Contact your administrator.', 403);
        RateLimiter::clear($key);
        Auth::login(User::find((int) $u['id']));
        Response::ok(['user' => Auth::user(), 'csrf_token' => Auth::csrfToken()], 'Welcome back.');
    }

    public function logout(Request $r, array $p): void { Auth::logout(); Auth::startSession(); Response::ok(null, 'Logged out.'); }

    public function me(Request $r, array $p): void
    {
        Response::ok(['user' => Auth::requireUser(), 'csrf_token' => Auth::csrfToken()]);
    }

    public function updateMe(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        $d = $this->validate($r, ['name' => 'nullable|string|min:2|max:120', 'phone' => 'nullable|phone', 'language' => 'nullable|in:en,fil']);
        $sets = []; $args = [];
        foreach (['name', 'phone', 'language'] as $f) if (array_key_exists($f, $d) && $d[$f] !== null) { $sets[] = "$f=?"; $args[] = $d[$f]; }
        if ($sets) { $args[] = $u['id']; Database::exec('UPDATE users SET ' . implode(',', $sets) . ' WHERE id=?', $args); }
        Response::ok(['user' => User::find((int) $u['id'])], 'Profile updated.');
    }

    public function changePassword(Request $r, array $p): void
    {
        $u = Auth::requireUser();
        $d = $this->validate($r, ['current_password' => 'required|string', 'new_password' => 'required|string|min:8|max:100']);
        $row = Database::one('SELECT password_hash FROM users WHERE id=?', [$u['id']]);
        if (!Auth::verify($d['current_password'], $row['password_hash'])) throw new HttpException('Current password is incorrect.', 422, ['current_password' => ['Incorrect.']]);
        Database::exec('UPDATE users SET password_hash=? WHERE id=?', [Auth::hash($d['new_password']), $u['id']]);
        Response::ok(null, 'Password changed.');
    }
}
