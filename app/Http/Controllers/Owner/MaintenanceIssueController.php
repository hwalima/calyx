<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;

/** Maintenance issue types were merged into the maintenance categories (ticket topics). */
class MaintenanceIssueController extends Controller
{
    public function index()
    {
        return redirect()->route('owner.setting.ticket-topic.index');
    }
}
