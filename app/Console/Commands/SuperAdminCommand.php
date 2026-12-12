<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SuperAdminCommand extends Command
{
    protected $signature = 'calyx:super-admin {email} {--revoke : Remove admin portal access}';

    protected $description = 'Give a property owner access to the admin portal (or revoke it)';

    public function handle()
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (is_null($user)) {
            $this->error('No user with that email.');
            return 1;
        }
        if ($user->role != USER_ROLE_OWNER) {
            $this->error('Only property owners can be given admin portal access.');
            return 1;
        }

        $user->is_super_admin = !$this->option('revoke');
        $user->save();

        $this->info($user->email . ($user->is_super_admin ? ' can now switch to the admin portal.' : ' no longer has admin portal access.'));
        return 0;
    }
}
