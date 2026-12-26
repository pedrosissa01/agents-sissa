<?php

namespace App\Console\Commands;

use App\Actions\CreateOwner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

#[Signature('sissa:create-owner {--name=} {--email=} {--organization=Sissa Studio}')]
#[Description('Cria o usuário proprietário e a organização inicial (sem cadastro público).')]
class CreateOwnerCommand extends Command
{
    public function handle(CreateOwner $createOwner): int
    {
        // getenv(): com config:cache (produção), variáveis passadas no `exec -e` não chegam ao config.
        $name = $this->option('name') ?: config('sissa.owner.name') ?: getenv('SISSA_OWNER_NAME') ?: $this->ask('Nome');
        $email = $this->option('email') ?: config('sissa.owner.email') ?: getenv('SISSA_OWNER_EMAIL') ?: $this->ask('E-mail');
        $password = config('sissa.owner.password') ?: getenv('SISSA_OWNER_PASSWORD') ?: $this->secret('Senha (mín. 12 caracteres, maiúsculas, minúsculas e números)');

        $validator = Validator::make(
            compact('name', 'email', 'password'),
            ['name' => ['required', 'max:255'], 'email' => ['required', 'email'], 'password' => ['required', Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        $user = $createOwner->handle($name, $email, $password, (string) $this->option('organization'));
        $this->components->info("Proprietário pronto: {$user->email}");

        return self::SUCCESS;
    }
}
