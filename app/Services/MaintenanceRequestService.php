<?php

namespace App\Services;

use App\Models\FileManager;
use App\Models\MaintenanceIssue;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\Tenant;
use App\Traits\ResponseTrait;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MaintenanceRequestService
{
    use ResponseTrait;

    /**
     * Requests the signed-in user may see:
     *  - owner / team member: everything of their owner
     *  - tenant: requests for their own unit
     *  - maintainer: requests on the properties assigned to them
     */
    public static function visibleQuery()
    {
        $user = auth()->user();
        $q = MaintenanceRequest::query()->where('maintenance_requests.owner_user_id', getOwnerUserId());
        if ($user->role == USER_ROLE_TENANT) {
            $tenant = $user->tenant;
            $q->where('maintenance_requests.property_id', $tenant->property_id ?? 0)
                ->where('maintenance_requests.unit_id', $tenant->unit_id ?? 0);
        } elseif ($user->role == USER_ROLE_MAINTAINER) {
            $q->whereIn('maintenance_requests.property_id', Property::where('owner_user_id', getOwnerUserId())->where('maintainer_id', $user->id)->pluck('id'));
        } elseif (!in_array($user->role, [USER_ROLE_OWNER, USER_ROLE_TEAM_MEMBER])) {
            $q->whereRaw('1 = 0');
        }
        return $q;
    }

    /** A tenant may only edit or delete requests they made themselves that nobody has started on. */
    private function tenantEditable($id): MaintenanceRequest
    {
        return self::visibleQuery()
            ->where('maintenance_requests.created_by', auth()->id())
            ->where('maintenance_requests.status', MAINTENANCE_REQUEST_STATUS_PENDING)
            ->findOrFail($id);
    }

    public static function statusLabel($status): string
    {
        if ($status == MAINTENANCE_REQUEST_STATUS_COMPLETE) {
            return '<div class="status-btn status-btn-green font-13 radius-4">' . __('Completed') . '</div>';
        } elseif ($status == MAINTENANCE_REQUEST_STATUS_INPROGRESS) {
            return '<div class="status-btn status-btn-orange font-13 radius-4">' . __('In Progress') . '</div>';
        }
        return '<div class="status-btn status-btn-red font-13 radius-4">' . __('Pending') . '</div>';
    }

    private static function statusText($status): string
    {
        return $status == MAINTENANCE_REQUEST_STATUS_COMPLETE ? __('Completed') : ($status == MAINTENANCE_REQUEST_STATUS_INPROGRESS ? __('In Progress') : __('Pending'));
    }

    public function getAll()
    {
        $maintenance = MaintenanceRequest::query()
            ->join('properties', 'maintenance_requests.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'maintenance_requests.unit_id', '=', 'property_units.id')
            ->join('maintenance_issues', 'maintenance_requests.issue_id', '=', 'maintenance_issues.id')
            ->where('maintenance_requests.owner_user_id', getOwnerUserId())
            ->select('maintenance_requests.id', 'maintenance_requests.details', 'maintenance_requests.status', 'properties.name as property_name', 'maintenance_issues.name as issue_name', 'property_units.unit_name')
            ->get();
        return $maintenance;
    }

    public function getAllData()
    {
        $maintenance = MaintenanceRequest::query()
            ->join('properties', 'maintenance_requests.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'maintenance_requests.unit_id', '=', 'property_units.id')
            ->join('maintenance_issues', 'maintenance_requests.issue_id', '=', 'maintenance_issues.id')
            ->where('maintenance_requests.owner_user_id', getOwnerUserId())
            ->select('maintenance_requests.*', 'properties.name as property_name', 'maintenance_issues.name as issue_name', 'property_units.unit_name');
        return datatables($maintenance)
            ->addIndexColumn()
            ->addColumn('details', function ($maintenance) {
                return Str::limit($maintenance->details, 50, '...');
            })
            ->addColumn('status', function ($maintenance) {
                return self::statusLabel($maintenance->status);
            })
            ->addColumn('action', function ($maintenance) {
                $id = $maintenance->id;
                return '<div class="tbl-action-btns d-inline-flex">
                            <button type="button" onclick="getEditModal(\'' . route('owner.maintenance-request.view', $id) . '\', \'#detailsModal\')" class="p-1 tbl-action-btn reminder" title="' . __('View') . '" aria-label="' . __('View') . '">
                                <span class="iconify" data-icon="solar:eye-linear"></span>
                            </button>
                            <button type="button" class="p-1 tbl-action-btn view" data-id="' . $id . '" title="' . __('Update progress') . '" aria-label="' . __('Update progress') . '"><span class="iconify" data-icon="solar:checklist-minimalistic-linear"></span></button>
                            <button type="button" class="p-1 tbl-action-btn edit" data-id="' . $id . '" title="' . __('Edit') . '" aria-label="' . __('Edit') . '"><span class="iconify" data-icon="solar:pen-new-square-linear"></span></button>
                            <button onclick="deleteItem(\'' . route('owner.maintenance-request.delete', $id) . '\', \'allMaintenanceDataTable\', \'POST\')" class="p-1 tbl-action-btn" title="' . __('Delete') . '" aria-label="' . __('Delete') . '"><span class="iconify" data-icon="solar:trash-bin-trash-linear"></span></button>
                        </div>';
            })
            ->rawColumns(['status', 'action'])
            ->make(true);
    }

    public function getAllDataByTenant()
    {
        $maintenance = MaintenanceRequest::query()
            ->join('properties', 'maintenance_requests.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'maintenance_requests.unit_id', '=', 'property_units.id')
            ->join('maintenance_issues', 'maintenance_requests.issue_id', '=', 'maintenance_issues.id')
            ->where('maintenance_requests.owner_user_id', getOwnerUserId())
            ->where('maintenance_requests.property_id', auth()->user()->tenant->property_id ?? 0)
            ->where('maintenance_requests.unit_id', auth()->user()->tenant->unit_id ?? 0)
            ->select('maintenance_requests.*', 'properties.name as property_name', 'maintenance_issues.name as issue_name', 'property_units.unit_name');

        return datatables($maintenance)
            ->addIndexColumn()
            ->addColumn('details', function ($maintenance) {
                return Str::limit($maintenance->details, 50, '...');
            })
            ->addColumn('status', function ($maintenance) {
                return self::statusLabel($maintenance->status);
            })
            ->addColumn('action', function ($maintenance) {
                $id = $maintenance->id;
                $button = '<div class="tbl-action-btns d-inline-flex">';
                $button .= '<button type="button" onclick="getEditModal(\'' . route('tenant.maintenance-request.view', $id) . '\', \'#viewModal\')" class="p-1 tbl-action-btn reminder" title="' . __('View') . '" aria-label="' . __('View') . '">
                                <span class="iconify" data-icon="solar:eye-linear"></span>
                            </button>';
                if ($maintenance->status == MAINTENANCE_REQUEST_STATUS_PENDING && $maintenance->created_by == auth()->id()) {
                    $button .= ' <button type="button" class="p-1 tbl-action-btn edit" data-id="' . $id . '" title="' . __('Edit') . '" aria-label="' . __('Edit') . '"><span class="iconify" data-icon="solar:pen-new-square-linear"></span></button>';
                    $button .= '<button onclick="deleteItem(\'' . route('tenant.maintenance-request.delete', $id) . '\', \'allDataTableDoc\', \'POST\')" class="p-1 tbl-action-btn" title="' . __('Delete') . '" aria-label="' . __('Delete') . '"><span class="iconify" data-icon="solar:trash-bin-trash-linear"></span></button>';
                }
                $button .= '</div>';
                return $button;
            })
            ->rawColumns(['status', 'action'])
            ->make(true);
    }

    public function getById($id)
    {
        $maintenance = auth()->user()->role == USER_ROLE_TENANT
            ? $this->tenantEditable($id)
            : self::visibleQuery()->findOrFail($id);
        return $maintenance?->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }

    public function getByPropertyId($id)
    {
        $maintenance = MaintenanceRequest::query()
            ->join('properties', 'maintenance_requests.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'maintenance_requests.unit_id', '=', 'property_units.id')
            ->join('maintenance_issues', 'maintenance_requests.issue_id', '=', 'maintenance_issues.id')
            ->select('maintenance_requests.*', 'properties.name as property_name', 'maintenance_issues.name as issue_name', 'property_units.unit_name')
            ->where('maintenance_requests.owner_user_id', getOwnerUserId())
            ->whereIn('maintenance_requests.property_id', $id)
            ->orderByDesc('maintenance_requests.id')
            ->get();
        return $maintenance?->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }


    public function store($request)
    {
        DB::beginTransaction();
        try {
            $authUser = auth()->user();
            $isTenant = $authUser->role == USER_ROLE_TENANT;
            if (!$isTenant && !in_array($authUser->role, [USER_ROLE_OWNER, USER_ROLE_TEAM_MEMBER])) {
                throw new Exception(__('You cannot do this.'));
            }
            $userId = getOwnerUserId();
            if ($isTenant) {
                if (!$authUser->tenant || $authUser->tenant->property_id != $request->property_id || $authUser->tenant->unit_id != $request->unit_id) {
                    throw new Exception(__('You can only report problems for your own unit.'));
                }
            }

            // The property, unit and issue type must all belong to this owner
            if (!Property::where('owner_user_id', $userId)->whereKey($request->property_id)->exists()) {
                throw new Exception(__('Property not found.'));
            }
            if ($request->filled('unit_id') && $request->unit_id != '0'
                && !PropertyUnit::where('property_id', $request->property_id)->whereKey($request->unit_id)->exists()) {
                throw new Exception(__('That unit is not part of this property.'));
            }
            if (!MaintenanceIssue::where('owner_user_id', $userId)->whereKey($request->issue_id)->exists()) {
                throw new Exception(__('Issue type not found.'));
            }

            $id = $request->get('id', '');
            $isNew = $id == '';
            if (!$isNew) {
                $maintenance = $isTenant ? $this->tenantEditable($id) : MaintenanceRequest::where('owner_user_id', $userId)->findOrFail($id);
            } else {
                $maintenance = new MaintenanceRequest();
            }
            if ($isTenant) {
                $request->merge(['status' => MAINTENANCE_REQUEST_STATUS_PENDING]);
            }

            // maintenance
            $maintenance->property_id = $request->property_id;
            $maintenance->owner_user_id = $userId;
            $maintenance->unit_id = ($request->filled('unit_id') && $request->unit_id != '0') ? $request->unit_id : null;
            $maintenance->issue_id = $request->issue_id;
            $maintenance->details = $request->details;
            if ($request->filled('created_date')) {
                $maintenance->created_date = $request->created_date;
            } elseif ($isNew) {
                $maintenance->created_date = now();
            }
            $maintenance->status = in_array($request->status, [MAINTENANCE_REQUEST_STATUS_COMPLETE, MAINTENANCE_REQUEST_STATUS_INPROGRESS, MAINTENANCE_REQUEST_STATUS_PENDING]) ? $request->status : MAINTENANCE_REQUEST_STATUS_PENDING;
            $maintenance->save();

            /*File Manager Call upload*/
            if ($request->hasFile('attach')) {
                $exitFile = FileManager::where('origin_type', 'App\Models\MaintenanceRequest')->where('id', $maintenance->attach_id)->first();
                if ($exitFile) {
                    $exitFile->removeFile();
                    $upload = $exitFile->updateUpload($exitFile->id, 'MaintenanceRequest', $request->attach);
                } else {
                    $newFile = new FileManager();
                    $upload = $newFile->upload('MaintenanceRequest', $request->attach);
                }

                if ($upload['status']) {
                    $maintenance->attach_id = $upload['file']->id;
                    $maintenance->save();
                    $upload['file']->origin_type = "App\Models\MaintenanceRequest";
                    $upload['file']->save();
                } else {
                    throw new Exception($upload['message']);
                }
            }
            /*End*/
            if ($isNew) {
                $property = Property::find($request->property_id);
                $title = __('New maintenance request');
                $body = Str::limit($request->details, 140);
                if ($property && $property->maintainer_id) {
                    addNotification($title, $body, route('maintainer.maintenance-request.index'), null, $property->maintainer_id, $authUser->id);
                }
                if ($isTenant) {
                    addNotification($title, $body, route('owner.maintenance-request.index'), null, $userId, $authUser->id);
                }
            }

            DB::commit();
            $message = $request->id ? __(UPDATED_SUCCESSFULLY) : __(CREATED_SUCCESSFULLY);
            return $this->success([], $message);
        } catch (Exception $e) {
            DB::rollBack();
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([], $message);
        }
    }

    public function getInfo($id)
    {
        $maintenance = MaintenanceRequest::query()
            ->join('properties', 'maintenance_requests.property_id', '=', 'properties.id')
            ->leftJoin('property_units', 'maintenance_requests.unit_id', '=', 'property_units.id')
            ->join('maintenance_issues', 'maintenance_requests.issue_id', '=', 'maintenance_issues.id')
            ->select('maintenance_requests.*', 'properties.name as property_name', 'maintenance_issues.name as issue_name', 'property_units.unit_name')
            ->where('maintenance_requests.id', $id)
            ->whereIn('maintenance_requests.id', self::visibleQuery()->select('maintenance_requests.id'))
            ->firstOrFail();

        $maintenance->attach = $maintenance->attach;
        $maintenance->invoice = $maintenance->invoice;
        return $maintenance?->makeHidden(['created_at', 'updated_at', 'deleted_at']);
    }

    public function statusChange($request)
    {
        DB::beginTransaction();
        try {
            $authUser = auth()->user();
            if ($authUser->role == USER_ROLE_TENANT) {
                throw new Exception(__('You cannot do this.'));
            }
            if ($request->filled('amount') && (!is_numeric($request->amount) || $request->amount < 0)) {
                throw new Exception(__('The cost must be a number of 0 or more.'));
            }
            if ($request->filled('resolved_date') && strtotime($request->resolved_date) === false) {
                throw new Exception(__('The resolved date is not a valid date.'));
            }
            $maintenance = self::visibleQuery()->findOrFail($request->id);
            $oldStatus = (int) $maintenance->status;
            $maintenance->status = in_array($request->status, [MAINTENANCE_REQUEST_STATUS_COMPLETE, MAINTENANCE_REQUEST_STATUS_INPROGRESS, MAINTENANCE_REQUEST_STATUS_PENDING]) ? $request->status : MAINTENANCE_REQUEST_STATUS_PENDING;
            if ($request->has('amount')) {
                $maintenance->amount = $request->filled('amount') ? $request->amount : null;
            }
            if ($maintenance->status == MAINTENANCE_REQUEST_STATUS_COMPLETE) {
                $maintenance->resolved_date = $request->filled('resolved_date') ? date('Y-m-d', strtotime($request->resolved_date)) : ($maintenance->resolved_date ?: now()->toDateString());
            } else {
                $maintenance->resolved_date = null;
            }
            $maintenance->save();

            /*File Manager Call upload*/
            if ($request->hasFile('invoice')) {
                $exitFile = FileManager::where('origin_type', 'App\Models\MaintenanceRequest')->where('id', $maintenance->invoice_id)->first();
                if ($exitFile) {
                    $exitFile->removeFile();
                    $upload = $exitFile->updateUpload($exitFile->id, 'MaintenanceRequest', $request->invoice);
                } else {
                    $newFile = new FileManager();
                    $upload = $newFile->upload('MaintenanceRequest', $request->invoice);
                }

                if ($upload['status']) {
                    $maintenance->invoice_id = $upload['file']->id;
                    $maintenance->save();
                    $upload['file']->origin_type = "App\Models\MaintenanceRequest";
                    $upload['file']->save();
                } else {
                    throw new Exception($upload['message']);
                }
            }
            /*End*/
            DB::commit();
            if ($oldStatus !== (int) $maintenance->status) {
                $this->notifyStatus($maintenance, $authUser);
            }
            $message = __(STATUS_UPDATED_SUCCESSFULLY);
            return $this->success([], $message);
        } catch (Exception $e) {
            DB::rollBack();
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([], $message);
        }
    }

    public function deleteById($id)
    {
        DB::beginTransaction();
        try {
            $user = auth()->user();
            if ($user->role == USER_ROLE_TENANT) {
                $information = $this->tenantEditable($id);
            } elseif (in_array($user->role, [USER_ROLE_OWNER, USER_ROLE_TEAM_MEMBER])) {
                $information = MaintenanceRequest::where('owner_user_id', getOwnerUserId())->findOrFail($id);
            } else {
                throw new Exception(__('You cannot do this.'));
            }
            $information->delete();
            DB::commit();
            $message = __(DELETED_SUCCESSFULLY);
            return $this->success([], $message);
        } catch (\Exception $e) {
            DB::rollBack();
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([], $message);
        }
    }

    public function viewById($id)
    {
        return self::visibleQuery()
            ->leftJoin('users', 'users.id', '=', 'maintenance_requests.created_by')
            ->leftJoin('properties', 'properties.id', '=', 'maintenance_requests.property_id')
            ->leftJoin('property_units', 'property_units.id', '=', 'maintenance_requests.unit_id')
            ->leftJoin('maintenance_issues', 'maintenance_issues.id', '=', 'maintenance_requests.issue_id')
            ->select('maintenance_requests.*', 'users.first_name', 'users.last_name', 'users.role',
                'properties.name as property_name', 'property_units.unit_name', 'maintenance_issues.name as issue_name')
            ->where('maintenance_requests.id', $id)
            ->firstOrFail();
    }

    /** Tell the people involved that a request moved on. */
    private function notifyStatus(MaintenanceRequest $m, $by): void
    {
        try {
            $title = __('Maintenance :id is now :status', ['id' => $m->request_id, 'status' => self::statusText($m->status)]);
            $body = Str::limit((string) $m->details, 140);
            $notify = [];
            // The tenant who reported it, or else whoever lives in the unit now
            $creator = \App\Models\User::find($m->created_by);
            if ($creator && $creator->role == USER_ROLE_TENANT) {
                $notify[$creator->id] = route('tenant.maintenance-request.index');
            } elseif ($m->unit_id) {
                $tenantUser = Tenant::where('unit_id', $m->unit_id)->where('status', TENANT_STATUS_ACTIVE)->value('user_id');
                if ($tenantUser) {
                    $notify[$tenantUser] = route('tenant.maintenance-request.index');
                }
            }
            // The owner hears when the maintainer updates it
            if ($by->role == USER_ROLE_MAINTAINER) {
                $notify[$m->owner_user_id] = route('owner.maintenance-request.index');
            }
            unset($notify[$by->id]);
            foreach ($notify as $userId => $url) {
                addNotification($title, $body, $url, null, $userId, $by->id);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

}
