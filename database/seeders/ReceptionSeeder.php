<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class ReceptionSeeder extends Seeder
{
    /**
     * What the demo reception account may do (permissions given directly, no roles since
     * 2026-12-01).
     *
     * @var list<string>
     */
    public const PERMISSIONS = ['ticket.photos.manage', 'ticket.delivery.browse', 'ticket.delivery.confirm'];

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        $user = [
            'nom' => 'reception',
            'prenom' => 'reception',
            'telephone' => '06788888888',
            'email' => 'reception@gmail.com',
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'remember_token' => Str::random(10),
        ];

        $reception = User::whereEmail('reception@gmail.com')->first();

        if (! $reception) {
            $newReception = User::create($user);

            $newReception->givePermissionTo(self::PERMISSIONS);
        } else {
            $reception->givePermissionTo(self::PERMISSIONS);
        }
    }
}
