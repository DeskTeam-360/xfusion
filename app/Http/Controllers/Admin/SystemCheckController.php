<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SystemCheckService;
use App\Support\WpAdmin;
use Illuminate\Support\Facades\Auth;

/** Admin page: plugin version, pending migrations and the database tables FUSION needs. WordPress administrators only. */
class SystemCheckController extends Controller
{
    public function index(SystemCheckService $check)
    {
        abort_unless(WpAdmin::isAdministrator((int) Auth::id()), 403);

        return view('admin.system-check.index', ['result' => $check->run()]);
    }
}
