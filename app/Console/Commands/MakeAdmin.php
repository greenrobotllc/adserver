<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

#[Signature('adserver:make-admin {email : Login email of the admin} {--name=Admin : Display name} {--password= : Password (omit to be prompted; avoid shell history)} {--generate : Generate a random password and print it}')]
#[Description('Create an admin user, or reset the password of an existing one')]
class MakeAdmin extends Command
{
    public function handle(): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));

        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('Invalid email address.');

            return self::FAILURE;
        }

        $generated = false;
        $password = $this->option('password');

        if ($this->option('generate')) {
            $password = Str::password(24);
            $generated = true;
        } elseif (! is_string($password) || $password === '') {
            if (! $this->input->isInteractive()) {
                $this->error('Pass --password or --generate when running non-interactively.');

                return self::FAILURE;
            }
            $password = (string) $this->secret('Password (min. 12 characters)');
            if ($password !== (string) $this->secret('Confirm password')) {
                $this->error('Passwords do not match.');

                return self::FAILURE;
            }
        }

        $validator = Validator::make(['password' => $password], ['password' => ['required', 'string', Password::min(12)]]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $exists = $user->exists;
        $user->name = $user->name ?: (string) $this->option('name');
        $user->password = $password; // hashed by the model cast
        $user->save();

        $this->info(($exists ? 'Updated password for ' : 'Created admin ').$email.'.');
        if ($generated) {
            $this->line('Password: '.$password);
        }

        return self::SUCCESS;
    }
}
