<?php
declare(strict_types=1);

use App\Controllers\{AuthController, PublicController, StreamController, CommuterController, DriverController, AdminController, OperatorController};

/** @var App\Core\Router $router */

// ---- Auth ----
$router->get('/api/csrf', [AuthController::class, 'csrf']);
$router->post('/api/register', [AuthController::class, 'register']);
$router->post('/api/login', [AuthController::class, 'login']);
$router->post('/api/logout', [AuthController::class, 'logout']);
$router->get('/api/me', [AuthController::class, 'me'], ['auth']);
$router->patch('/api/me', [AuthController::class, 'updateMe'], ['auth']);
$router->post('/api/password/change', [AuthController::class, 'changePassword'], ['auth']);

// ---- Public ----
$router->get('/api/config', [PublicController::class, 'config']);
$router->get('/api/routes', [PublicController::class, 'routes']);
$router->get('/api/routes/{id}', [PublicController::class, 'route']);
$router->get('/api/routes/{id}/stops', [PublicController::class, 'routeStops']);
$router->get('/api/stops', [PublicController::class, 'stops']);
$router->get('/api/stops/{id}', [PublicController::class, 'stop']);
$router->get('/api/stops/{id}/arrivals', [PublicController::class, 'arrivals']);
$router->get('/api/vehicles/live', [PublicController::class, 'live']);
$router->get('/api/stream/vehicles', [StreamController::class, 'vehicles']);
$router->get('/api/announcements', [PublicController::class, 'announcements']);
$router->get('/api/share/{token}', [PublicController::class, 'share']);
$router->get('/api/route-finder', [CommuterController::class, 'routeFinder']);

// ---- Commuter (any logged-in user unless stated) ----
$router->get('/api/favorites', [CommuterController::class, 'favorites'], ['auth']);
$router->post('/api/favorites', [CommuterController::class, 'addFavorite'], ['auth']);
$router->delete('/api/favorites/{id}', [CommuterController::class, 'deleteFavorite'], ['auth']);
$router->get('/api/search-history', [CommuterController::class, 'searchHistory'], ['auth']);
$router->get('/api/trips/recent', [CommuterController::class, 'recentTrips'], ['auth']);
$router->post('/api/ratings', [CommuterController::class, 'rate'], ['role:commuter']);
$router->post('/api/reports', [CommuterController::class, 'report'], ['auth']);
$router->get('/api/reports/mine', [CommuterController::class, 'myReports'], ['auth']);
$router->post('/api/lost-items', [CommuterController::class, 'lostCreate'], ['auth']);
$router->get('/api/lost-items', [CommuterController::class, 'lostList'], ['auth']);
$router->patch('/api/lost-items/{id}', [CommuterController::class, 'lostRespond'], ['role:driver,admin']);
$router->post('/api/share-ride', [CommuterController::class, 'shareRide'], ['auth']);
$router->get('/api/notifications', [CommuterController::class, 'notifications'], ['auth']);
$router->post('/api/notifications/read', [CommuterController::class, 'readNotifications'], ['auth']);

// ---- Driver ----
$router->get('/api/driver/vehicles', [DriverController::class, 'vehicles'], ['role:driver']);
$router->post('/api/trips/start', [DriverController::class, 'start'], ['role:driver']);
$router->post('/api/trips/end', [DriverController::class, 'end'], ['role:driver']);
$router->post('/api/location', [DriverController::class, 'location'], ['role:driver']);
$router->patch('/api/trips/{id}/seats', [DriverController::class, 'seats'], ['role:driver']);
$router->post('/api/sos', [DriverController::class, 'sos'], ['role:driver']);
$router->get('/api/driver/history', [DriverController::class, 'history'], ['role:driver']);
$router->get('/api/driver/ratings', [DriverController::class, 'ratings'], ['role:driver']);

// ---- Operator / cooperative ----
$router->get('/api/operator/overview', [OperatorController::class, 'overview'], ['role:operator,admin']);
$router->post('/api/operator/vehicles', [OperatorController::class, 'vehicleCreate'], ['role:operator,admin']);
$router->patch('/api/operator/vehicles/{id}/driver', [OperatorController::class, 'vehicleAssign'], ['role:operator,admin']);

// ---- Admin ----
$A = ['role:admin'];
$router->get('/api/admin/dashboard', [AdminController::class, 'dashboard'], $A);
$router->get('/api/admin/live', [AdminController::class, 'live'], $A);
$router->get('/api/admin/routes', [AdminController::class, 'routes'], $A);
$router->get('/api/admin/routes/{id}', [AdminController::class, 'routeShow'], $A);
$router->post('/api/admin/routes', [AdminController::class, 'routeCreate'], $A);
$router->patch('/api/admin/routes/{id}', [AdminController::class, 'routeUpdate'], $A);
$router->delete('/api/admin/routes/{id}', [AdminController::class, 'routeDelete'], $A);
$router->post('/api/admin/stops', [AdminController::class, 'stopCreate'], $A);
$router->patch('/api/admin/stops/{id}', [AdminController::class, 'stopUpdate'], $A);
$router->delete('/api/admin/stops/{id}', [AdminController::class, 'stopDelete'], $A);
$router->get('/api/admin/vehicles', [AdminController::class, 'vehicles'], $A);
$router->post('/api/admin/vehicles', [AdminController::class, 'vehicleCreate'], $A);
$router->patch('/api/admin/vehicles/{id}', [AdminController::class, 'vehicleUpdate'], $A);
$router->delete('/api/admin/vehicles/{id}', [AdminController::class, 'vehicleDelete'], $A);
$router->get('/api/admin/drivers', [AdminController::class, 'drivers'], $A);
$router->patch('/api/admin/drivers/{id}/approve', [AdminController::class, 'driverApprove'], $A);
$router->patch('/api/admin/drivers/{id}/reject', [AdminController::class, 'driverReject'], $A);
$router->get('/api/admin/users', [AdminController::class, 'users'], $A);
$router->post('/api/admin/users', [AdminController::class, 'userCreate'], $A);
$router->patch('/api/admin/users/{id}', [AdminController::class, 'userUpdate'], $A);
$router->delete('/api/admin/users/{id}', [AdminController::class, 'userDelete'], $A);
$router->get('/api/admin/operators', [AdminController::class, 'operators'], $A);
$router->post('/api/admin/operators', [AdminController::class, 'operatorCreate'], $A);
$router->get('/api/admin/announcements', [AdminController::class, 'announcements'], $A);
$router->post('/api/admin/announcements', [AdminController::class, 'announcementCreate'], $A);
$router->patch('/api/admin/announcements/{id}', [AdminController::class, 'announcementUpdate'], $A);
$router->delete('/api/admin/announcements/{id}', [AdminController::class, 'announcementDelete'], $A);
$router->get('/api/admin/reports', [AdminController::class, 'reports'], $A);
$router->patch('/api/admin/reports/{id}', [AdminController::class, 'reportUpdate'], $A);
$router->get('/api/admin/uploads/{name}', [AdminController::class, 'reportPhoto'], $A);
$router->get('/api/admin/sos', [AdminController::class, 'sos'], $A);
$router->patch('/api/admin/sos/{id}', [AdminController::class, 'sosUpdate'], $A);
$router->get('/api/admin/analytics', [AdminController::class, 'analytics'], $A);
$router->get('/api/admin/trips', [AdminController::class, 'trips'], $A);
$router->get('/api/admin/trips/{id}/replay', [AdminController::class, 'replay'], $A);
$router->get('/api/admin/export', [AdminController::class, 'export'], $A);
$router->get('/api/admin/audit', [AdminController::class, 'audit'], $A);
$router->get('/api/admin/settings', [AdminController::class, 'settings'], $A);
$router->patch('/api/admin/settings', [AdminController::class, 'settingsUpdate'], $A);
