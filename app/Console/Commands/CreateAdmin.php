<?php

namespace App\Console\Commands;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'portal:create-admin {--name=} {--email=} {--password=} {--branch=}';

    protected $description = 'Create (or promote) a super admin account';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Full name');
        $email = $this->option('email') ?: $this->ask('Email address');
        $password = $this->option('password') ?: $this->secret('Password (min 8 characters)');

        $v = Validator::make(compact('name', 'email', 'password'), [
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8',
        ]);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $branch = $this->option('branch')
            ? Branch::find($this->option('branch'))
            : (Branch::first() ?? Branch::create(['name' => 'Main Campus', 'slug' => 'main', 'address' => '']));

        if (! $branch) {
            $this->error('That branch does not exist.');

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $email]);
        $existing = $user->exists;
        $user->forceFill(['name' => $name, 'password' => $password, 'is_admin' => true, 'branch_id' => $user->branch_id ?: $branch->id])->save();

        $this->info(($existing ? 'Promoted existing user' : 'Created super admin') . " {$email}. Sign in at /admin.");

        return self::SUCCESS;
    }
}
