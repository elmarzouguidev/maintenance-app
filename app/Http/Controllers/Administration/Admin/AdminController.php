<?php

namespace App\Http\Controllers\Administration\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Application\Admin\AdminFormRequest;
use App\Http\Requests\Application\Admin\AdminPermissionFormRequest;
use App\Http\Requests\Application\Admin\AdminUpdateFormRequest;
use App\Models\User;
use App\Support\PermissionGroups;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Users, managed with permissions only (no roles but SuperAdmin, user decision 2026-12-01): the
 * list (admin.browse), the account (admin.create, admin.edit), the permissions on their own page
 * (admin.permissions.manage); deleting is for a SuperAdmin (route). A SuperAdmin's account and
 * permissions are only changed by a SuperAdmin, and the developer's account by nobody.
 */
class AdminController extends Controller
{
    public const SUPER_ADMIN = 'SuperAdmin';

    /**
     * The developer's account: listed without actions, never changed from the app.
     */
    public const PROTECTED_EMAIL = 'abdelgha4or@gmail.com';

    public function index(): View
    {
        $admins = User::with('roles:id,name')->withCount('permissions')->orderByDesc('active')->get();

        return view('theme.pages.Admin.index', compact('admins'));
    }

    public function create(): View
    {
        return view('theme.pages.Admin.__create.index');
    }

    public function store(AdminFormRequest $request): RedirectResponse
    {
        $user = new User;
        $user->nom = $request->nom;
        $user->prenom = $request->prenom;
        $user->telephone = $request->telephone;
        $user->email = $request->email;
        $user->password = Hash::make($request->password);
        $user->public_password = $request->password;
        $user->save();

        if ($request->user()->can('admin.permissions.manage')) {
            return redirect()->route('admin:admins.permissions', $user->uuid)
                ->with('success', 'L’utilisateur a été ajouté : choisissez maintenant ses permissions.');
        }

        return redirect()->route('admin:admins')->with('success', 'L’utilisateur a été ajouté, sans permission pour l’instant.');
    }

    public function edit(User $admin): View
    {
        $this->ensureManageable($admin);

        return view('theme.pages.Admin.__profile.index', compact('admin'));
    }

    public function update(AdminUpdateFormRequest $request, User $admin): RedirectResponse
    {
        $this->ensureManageable($admin);

        $admin->nom = $request->nom;
        $admin->prenom = $request->prenom;
        $admin->telephone = $request->telephone;
        $admin->email = $request->email;
        $admin->active = $request->boolean('active');

        $request->whenFilled('password', function ($input) use ($admin) {
            $admin->password = Hash::make($input);
            $admin->public_password = $input;
        });

        $admin->save();

        return redirect()->back()->with('success', 'Le compte a été enregistré.');
    }

    public function permissions(User $admin): View
    {
        $this->ensureManageable($admin);

        return view('theme.pages.Admin.__permissions.index', [
            'admin' => $admin,
            'groups' => PermissionGroups::all(),
            'granted' => $admin->getDirectPermissions()->pluck('name')->all(),
        ]);
    }

    /**
     * The user's permissions become exactly the ticked ones. Only a SuperAdmin makes someone
     * SuperAdmin or not, and never removes it from themselves.
     */
    public function syncPermission(AdminPermissionFormRequest $request, User $admin): RedirectResponse
    {
        $this->ensureManageable($admin);

        $admin->syncPermissions($request->validated('permissions', []));

        if ($request->user()->hasRole(self::SUPER_ADMIN) && ! $admin->is($request->user())) {
            $request->boolean('super_admin') ? $admin->assignRole(self::SUPER_ADMIN) : $admin->removeRole(self::SUPER_ADMIN);
        }

        return redirect()->back()->with('success', 'Les permissions de '.$admin->full_name.' ont été enregistrées.');
    }

    public function delete(Request $request): RedirectResponse
    {
        $request->validate(['adminId' => 'required|uuid']);

        $admin = User::whereUuid($request->adminId)->firstOrFail();

        abort_if($admin->email === self::PROTECTED_EMAIL, 403);

        // Still does nothing (BL-65): what deleting a user does is the user's decision.

        return redirect()->back()->with('success', "L' Admin  a éte supprimer  avec success");
    }

    /**
     * Nobody changes the developer's account, and only a SuperAdmin changes a SuperAdmin's (a
     * user with admin.edit could otherwise take it over by resetting its password).
     */
    private function ensureManageable(User $admin): void
    {
        abort_if($admin->email === self::PROTECTED_EMAIL, 403);
        abort_if($admin->hasRole(self::SUPER_ADMIN) && ! auth()->user()->hasRole(self::SUPER_ADMIN), 403);
    }
}
