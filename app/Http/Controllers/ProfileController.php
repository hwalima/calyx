<?php

namespace App\Http\Controllers;

use App\Models\FileManager;
use App\Models\Owner;
use App\Models\Tenant;
use App\Models\TenantDetails;
use App\Models\User;
use App\Traits\ResponseTrait;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    use ResponseTrait;
    public function myProfile()
    {
        $data['pageTitle'] = __('My Profile');
        if ((auth()->user()->role == USER_ROLE_OWNER) || (auth()->user()->role == USER_ROLE_TEAM_MEMBER)) {
            $data['owner'] = Owner::query()
                ->leftJoin('file_managers', 'owners.logo_id', '=', 'file_managers.id')
                ->where('user_id', auth()->id())
                ->select(['owners.print_name', 'owners.print_address', 'owners.print_contact', 'owners.signatory_name', 'owners.signatory_title',
                    'file_managers.folder_name', 'file_managers.file_name'])
                ->first();
            if (auth()->user()->role == USER_ROLE_OWNER) {
                $data['documentOwner'] = \App\Support\DocumentOwner::info((int) auth()->id());
            }
        }

        if (auth()->user()->role == USER_ROLE_TENANT) {
            $data['tenant'] = Tenant::where('user_id', auth()->id())->first();
            $data['details'] = TenantDetails::where('tenant_id', $data['tenant']->id)->first();
        }
        return view('common.profile.my-profile', $data);
    }

    public function profileUpdate(Request $request)
    {
        $authId = auth()->id();
        $request->validate([
            'first_name' => 'required|max:191',
            'last_name' => 'required|max:191',
            'email' => 'required|email|max:191|unique:users,email,' . $authId,
            'contact_number' => 'bail|numeric|unique:users,contact_number,' . $authId,
            'signature' => 'nullable|image|mimes:png,jpg,jpeg|max:2048',
            'signature_drawn' => 'nullable|string|max:1500000',
            'signatory_name' => 'nullable|string|max:120',
            'signatory_title' => 'nullable|string|max:120',
        ], [
            'signature.image' => __('The signature must be a PNG or JPG picture.'),
            'signature.mimes' => __('The signature must be a PNG or JPG picture.'),
            'signature.max' => __('The signature picture must be smaller than 2 MB.'),
        ]);

        try {
            DB::beginTransaction();
            $user = User::find($authId);
            $user->first_name = $request->first_name;
            $user->last_name = $request->last_name;
            $user->contact_number = $request->contact_number;
            $user->date_of_birth = $request->date_of_birth;
            $user->nid_number = $request->nid_number;
            if (auth()->user()->role == USER_ROLE_ADMIN || auth()->user()->role == USER_ROLE_OWNER || auth()->user()->role == USER_ROLE_TEAM_MEMBER) {
                $user->email = $request->email;
            }
            $user->save();
            if (auth()->user()->role == USER_ROLE_OWNER) {
                $owner = Owner::where('user_id', auth()->id())->first();
                $owner->print_name = $request->print_name;
                $owner->print_address = $request->print_address;
                $owner->print_contact = $request->print_contact;
                $owner->save();

                if ($request->hasFile('print_logo')) {
                    $existFile = FileManager::where('origin_type', 'App\Models\Owner')->where('id', $owner->logo_id)->first();
                    if ($existFile) {
                        $existFile->removeFile();
                        $upload = $existFile->updateUpload($existFile->id, 'Owner', $request->print_logo);
                    } else {
                        $newFile = new FileManager();
                        $upload = $newFile->upload('Owner', $request->print_logo);
                    }

                    if ($upload['status']) {
                        $owner->logo_id =  $upload['file']->id;
                        $owner->save();
                        $upload['file']->origin_id = $owner->id;
                        $upload['file']->origin_type = "App\Models\Owner";
                        $upload['file']->save();
                    } else {
                        throw new Exception($upload['message']);
                    }
                }

                $this->saveSignature($request, $owner);
            }
            if (auth()->user()->role == USER_ROLE_TENANT) {
                $tenant = Tenant::where('user_id', auth()->id())->first();
                $tenant->job = $request->job;
                $tenant->family_member = $request->family_member;
                $tenant->age = $request->age;
                $tenant->save();

                $details = TenantDetails::where('tenant_id', $tenant->id)->first();
                $details->permanent_country_id = $request->permanent_country_id;
                $details->permanent_state_id = $request->permanent_state_id;
                $details->permanent_city_id = $request->permanent_city_id;
                $details->permanent_address = $request->permanent_address;
                $details->permanent_zip_code = $request->permanent_zip_code;

                $details->previous_country_id = $request->previous_country_id;
                $details->previous_state_id = $request->previous_state_id;
                $details->previous_city_id = $request->previous_city_id;
                $details->previous_address = $request->previous_address;
                $details->previous_zip_code = $request->previous_zip_code;
                $details->save();
            }
            /*File Manager Call upload*/
            if ($request->image) {
                $new_file = FileManager::where('origin_type', 'App\Models\User')->where('origin_id', $user->id)->first();

                if ($new_file) {
                    $new_file->removeFile();
                    $upload = $new_file->updateUpload($new_file->id, 'User', $request->image);
                } else {
                    $new_file = new FileManager();
                    $upload = $new_file->upload('User', $request->image);
                }

                if ($upload['status']) {
                    $upload['file']->origin_id = $user->id;
                    $upload['file']->origin_type = "App\Models\User";
                    $upload['file']->save();
                } else {
                    throw new Exception($upload['message']);
                }
            }
            DB::commit();
            $this->staleSignature?->removeFile();
        } catch (\Exception $e) {
            DB::rollback();
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', __('Updated Successfully'));
    }

    /**
     * The owner's signature for documents: an uploaded picture, one drawn on
     * the profile page (sent as a PNG data URL), or removed.
     */
    private ?FileManager $staleSignature = null;

    private function saveSignature(Request $request, Owner $owner): void
    {
        $owner->signatory_name = trim((string) $request->signatory_name) ?: null;
        $owner->signatory_title = trim((string) $request->signatory_title) ?: null;

        $file = $request->file('signature');
        $tmp = null;
        if (!$file && $request->filled('signature_drawn')) {
            if (!preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $request->signature_drawn, $m)) {
                throw new Exception(__('The drawn signature could not be read. Please draw it again.'));
            }
            $png = base64_decode($m[1], true);
            if ($png === false || strncmp($png, "\x89PNG\r\n\x1a\n", 8) !== 0) {
                throw new Exception(__('The drawn signature could not be read. Please draw it again.'));
            }
            $tmp = tempnam(sys_get_temp_dir(), 'sig');
            file_put_contents($tmp, $png);
            $file = new \Illuminate\Http\UploadedFile($tmp, 'signature.png', 'image/png', null, true);
        }

        try {
            $old = $owner->signature_id ? FileManager::find($owner->signature_id) : null;
            if ($file) {
                $upload = (new FileManager())->upload('Signature', $file);
                if (!$upload['status']) {
                    throw new Exception($upload['message']);
                }
                $upload['file']->origin_id = $owner->id;
                $upload['file']->origin_type = 'App\Models\Owner';
                $upload['file']->save();
                $owner->signature_id = $upload['file']->id;
            } elseif ($request->boolean('remove_signature')) {
                $owner->signature_id = null;
            }
            if ($old && (int) $old->id !== (int) $owner->signature_id) {
                $old->delete();
                $this->staleSignature = $old; // its file goes once the save has committed
            }
            $owner->save();
        } finally {
            if ($tmp && is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }

    public function changePassword()
    {
        $data['pageTitle'] = __('Change Password');
        return view('common.profile.change-password', $data);
    }

    public function changePasswordUpdate(Request $request)
    {
        $request->validate([
            'current_password' => 'required',
            'password' => 'required|confirmed|min:6'
        ]);

        $hashedPassword = Auth::user()->password;
        if (Hash::check($request->current_password, $hashedPassword)) {
            $user = User::find(Auth::id());
            $user->password = Hash::make($request->password);
            $user->save();
            return redirect()->back()->with('success', __('Updated Successfully'));
        } else {
            return redirect()->back()->with('error', 'Current password does not matched!');
        }
    }

    public function deleteMyAccount(Request $request)
    {
        $request->validate([
            'email' => 'email|required',
            'password' => 'required'
        ]);

        DB::beginTransaction();
        try {
            $authUser = Auth::user();
            if (!Hash::check($request->password, $authUser->password) || $authUser->email != $request->email) {
                throw new Exception(__('Information does not matched!'));
            }
            if ($authUser->role == USER_ROLE_ADMIN || $authUser->role == USER_ROLE_OWNER) {
                throw new Exception(__('This is admin account'));
            }
            $user = User::find($authUser->id);
            $user->status = USER_STATUS_DELETED;
            $user->save();
            DB::commit();
            auth()->logout();
            return $this->success([], __('Account Deleted Successfully'));
        } catch (Exception $e) {
            DB::rollBack();
            $message = getErrorMessage($e, $e->getMessage());
            return $this->error([],  $message);
        }
    }
}
