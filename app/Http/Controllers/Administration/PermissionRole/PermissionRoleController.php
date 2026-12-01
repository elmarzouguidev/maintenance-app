<?php

namespace App\Http\Controllers\Administration\PermissionRole;

use App\Http\Controllers\Controller;
use App\Http\Requests\Application\PermissionRole\PermissionFormRequest;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Permission;

/**
 * The permissions list (roles were removed on 2026-12-01: users get permissions directly).
 */
class PermissionRoleController extends Controller
{
    public function indexPermission()
    {
        $permissions = Permission::paginate(10);

        return view('theme.pages.PermissionRole.Permission.index', compact('permissions'));
    }

    public function createPermission(PermissionFormRequest $request)
    {
        Permission::create(['name' => $request->name, 'guard_name' => 'admin']);

        return redirect()->back()->with('success', 'La Permission  a éte ajouter  avec success');
    }

    public function deletePermission(Request $request)
    {
        $request->validate(['permissionId' => 'required|integer']);

        $permission = Permission::findOrFail($request->permissionId);

        if ($permission) {
            // $permission->delete();

            return redirect()->back()->with('success', 'La Permission  a éte supprimer  avec success');
        }

        return redirect()->back()->with('success', 'un problem a été détécter ... ');
    }
}
