<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

class SetAdministrator extends Command
{
    protected $signature = 'admin:access {email : Existing account email} {--revoke : Remove administrator access}';

    protected $description = 'Grant or revoke access to aggregate administration reports';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('No account matches this email.');

            return self::FAILURE;
        }
        $user->forceFill(['is_admin' => ! $this->option('revoke')])->save();
        $this->info($user->is_admin ? 'Administrator access granted.' : 'Administrator access revoked.');

        return self::SUCCESS;
    }
}
