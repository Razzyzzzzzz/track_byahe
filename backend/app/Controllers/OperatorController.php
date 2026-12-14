<?php
declare(strict_types=1);
namespace App\Controllers;

use App\Core\{Auth, Database, HttpException, Request, Response};

/** TODA / cooperative managers: see and manage vehicles + drivers under their operator(s). */
final class OperatorController extends Controller
{
    private function operatorIds(array $u): array
    {
        if ($u['role'] === 'admin') return array_map('intval', array_column(Database::all('SELECT id FROM operators'), 'id'));
        return array_map('intval', array_column(Database::all('SELECT operator_id id FROM operator_members WHERE user_id=?', [$u['id']]), 'id'));
    }
    public function overview(Request $r, array $p): void
    {
        $u = Auth::requireRole('operator', 'admin');
        $ids = $this->operatorIds($u);
        if (!$ids) Response::ok(['operators' => [], 'vehicles' => [], 'drivers' => []]);
        $in = implode(',', array_fill(0, count($ids), '?'));
        Response::ok([
            'operators' => Database::all("SELECT * FROM operators WHERE id IN ($in)", $ids),
            'vehicles' => Database::all("SELECT v.*, u.name driver_name, (SELECT COUNT(*) FROM trips t WHERE t.vehicle_id=v.id AND t.status='active') on_trip FROM vehicles v LEFT JOIN users u ON u.id=v.driver_id WHERE v.operator_id IN ($in) ORDER BY v.id DESC", $ids),
            'drivers' => Database::all("SELECT DISTINCT u.id,u.name,u.phone,u.status FROM users u JOIN vehicles v ON v.driver_id=u.id WHERE v.operator_id IN ($in)", $ids),
        ]);
    }
    public function vehicleCreate(Request $r, array $p): void
    {
        $u = Auth::requireRole('operator', 'admin');
        $d = $this->validate($r, ['operator_id' => 'required|int', 'plate_no' => 'required|string|max:20', 'type' => 'required|in:jeep,tricycle,bus,van,etrike', 'capacity' => 'nullable|int|between:1,80', 'driver_email' => 'nullable|email']);
        if (!in_array($d['operator_id'], $this->operatorIds($u), true)) throw new HttpException('Not your operator.', 403);
        $plate = strtoupper($d['plate_no']);
        if (Database::val('SELECT 1 FROM vehicles WHERE plate_no=?', [$plate])) throw new HttpException('Plate number already exists.', 422);
        $driver = !empty($d['driver_email']) ? Database::one("SELECT id FROM users WHERE email=? AND role='driver'", [strtolower($d['driver_email'])]) : null;
        $id = Database::insert('INSERT INTO vehicles (driver_id,operator_id,plate_no,type,capacity,status) VALUES (?,?,?,?,?,?)', [$driver['id'] ?? null, $d['operator_id'], $plate, $d['type'], $d['capacity'] ?? 16, 'pending']);
        Response::created(['id' => $id], 'Vehicle submitted. An admin will verify the plate.');
    }
    public function vehicleAssign(Request $r, array $p): void
    {
        $u = Auth::requireRole('operator', 'admin');
        $d = $this->validate($r, ['driver_email' => 'required|email']);
        $v = Database::one('SELECT * FROM vehicles WHERE id=?', [$p['id']]);
        if (!$v || !in_array((int) $v['operator_id'], $this->operatorIds($u), true)) throw new HttpException('Vehicle not found.', 404);
        $drv = Database::one("SELECT id FROM users WHERE email=? AND role='driver' AND status='active'", [strtolower($d['driver_email'])]);
        if (!$drv) throw new HttpException('No active driver with that email.', 404);
        Database::exec('UPDATE vehicles SET driver_id=? WHERE id=?', [$drv['id'], $v['id']]);
        Response::ok(null, 'Driver assigned.');
    }
}
