<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * The owner details printed on Calyx documents: name, address, contact, logo
 * and, once uploaded on My Profile, the signature every document is signed with.
 */
class DocumentOwner
{
    public static function info(int $ownerUserId): object
    {
        $o = DB::table('owners')
            ->leftJoin('file_managers as logo', 'owners.logo_id', '=', 'logo.id')
            ->leftJoin('file_managers as sig', function ($j) {
                $j->on('owners.signature_id', '=', 'sig.id')->whereNull('sig.deleted_at');
            })
            ->leftJoin('users', 'users.id', '=', 'owners.user_id')
            ->where('owners.user_id', $ownerUserId)
            ->select([
                'owners.print_name', 'owners.print_address', 'owners.print_contact',
                'owners.signatory_name', 'owners.signatory_title',
                'logo.folder_name', 'logo.file_name',
                'sig.folder_name as sig_folder', 'sig.file_name as sig_file',
                'users.first_name', 'users.last_name', 'users.email',
            ])
            ->first();

        $person = trim(($o->first_name ?? '') . ' ' . ($o->last_name ?? ''));

        return (object) [
            'name' => $o->print_name ?? null ?: getOption('app_name'),
            'address' => $o->print_address ?? null ?: getOption('app_location'),
            'contact' => $o->print_contact ?? null ?: getOption('app_contact_number'),
            'email' => $o->email ?? null,
            'logo' => !empty($o->file_name) ? assetUrl($o->folder_name . '/' . $o->file_name) : getSettingImage('app_logo'),
            'signature' => !empty($o->sig_file) ? assetUrl($o->sig_folder . '/' . $o->sig_file) : null,
            'signatory' => $o->signatory_name ?? null ?: ($person ?: null),
            'signatory_title' => ($o->signatory_title ?? null) ?: null,
            // The footer line comes from Settings > General, falling back to the owner's own details.
            'footer' => implode(' · ', array_filter([
                getOption('app_name') ?: ($o->print_name ?? null),
                getOption('app_contact_number') ?: ($o->print_contact ?? null),
                getOption('app_email') ?: ($o->email ?? null),
            ])),
        ];
    }
}
