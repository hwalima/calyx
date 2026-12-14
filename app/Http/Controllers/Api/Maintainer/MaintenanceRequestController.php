<?php

namespace App\Http\Controllers\Api\Maintainer;

use App\Http\Controllers\Api\BaseMaintenanceApiController;

class MaintenanceRequestController extends BaseMaintenanceApiController
{
    public function index()
    {
        return $this->success(['requests' => $this->listShaped()]);
    }
}
