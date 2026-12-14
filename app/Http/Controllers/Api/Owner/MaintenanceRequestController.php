<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Api\BaseMaintenanceApiController;

class MaintenanceRequestController extends BaseMaintenanceApiController
{
    public function index()
    {
        return $this->success(['maintenanceRequests' => $this->listShaped()]);
    }

    public function delete($id)
    {
        return $this->tickets->deleteById($id);
    }
}
