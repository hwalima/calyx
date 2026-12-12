<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Lets an owner flagged as super admin move between their own owner
 * portal and the platform admin portal without signing out.
 *
 * Every admin screen and query is scoped to the admin account's id, so the
 * switch signs the session in as that account and remembers who started
 * it; switching back returns to that same owner and nobody else.
 */
class PortalSwitchController extends Controller
{
    public const ORIGIN_KEY = 'cx_portal_origin';

    public function toAdmin(Request $request)
    {
        $user = Auth::user();
        if (!$user->is_super_admin || $user->role != USER_ROLE_OWNER || $user->status != USER_STATUS_ACTIVE) {
            abort(403);
        }

        $admin = User::where('role', USER_ROLE_ADMIN)->orderBy('id')->first();
        if (is_null($admin)) {
            abort(404);
        }

        Auth::login($admin);
        $request->session()->put(self::ORIGIN_KEY, $user->id);

        return redirect()->route('admin.dashboard')->with('success', __('Switched to the admin portal'));
    }

    public function toOwner(Request $request)
    {
        $originId = $request->session()->get(self::ORIGIN_KEY);
        $origin = $originId ? User::find($originId) : null;

        if (is_null($origin) || !$origin->is_super_admin || $origin->role != USER_ROLE_OWNER || $origin->status != USER_STATUS_ACTIVE) {
            $request->session()->forget(self::ORIGIN_KEY);
            abort(403);
        }

        Auth::login($origin);
        $request->session()->forget(self::ORIGIN_KEY);

        return redirect()->route('owner.dashboard')->with('success', __('Switched to your owner portal'));
    }
}
