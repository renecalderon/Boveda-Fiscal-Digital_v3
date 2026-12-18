<?php

namespace App\Http\Controllers;

use App\Exports\RoleUsersExport;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;

class RoleController extends Controller
{
    function __construct()
    {
        $this->middleware('permission:role-list|role-create|role-edit|role-delete', ['only' => ['index','store','exportUsers']]);
        $this->middleware('permission:role-create', ['only' => ['create','store']]);
        $this->middleware('permission:role-edit', ['only' => ['edit','update']]);
        $this->middleware('permission:role-delete', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $data = Role::orderBy('id','DESC')->paginate(10);

        return view('roles.index', compact('data'));
    }

    public function create()
    {
        $permission = Permission::get();

        return view('roles.create', compact('permission'));
    }

    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required|unique:roles,name',
            'permission' => 'required',
        ]);

        $role = Role::create(['name' => $request->input('name')]);
        $role->syncPermissions($this->idsDePermisos($request));

        return redirect()->route('roles.index')
            ->with('success', 'Role creado.');
    }

    public function show($id)
    {
        $role = Role::find($id);
        $rolePermissions = Permission::join('role_has_permissions', 'role_has_permissions.permission_id', 'permissions.id')
            ->where('role_has_permissions.role_id',$id)
            ->get();
        $roleUsers = $role->users()
            ->orderBy('name')
            ->orderBy('apellido_paterno')
            ->get();

        return view('roles.show', compact('role', 'rolePermissions', 'roleUsers'));
    }

    public function exportUsers($id)
    {
        $role = Role::findOrFail($id);
        $roleUsers = $role->users()
            ->orderBy('name')
            ->orderBy('apellido_paterno')
            ->get();

        $filename = 'usuarios-rol-' . Str::slug($role->name) . '.xlsx';

        return Excel::download(new RoleUsersExport($role->name, $roleUsers), $filename);
    }

    public function edit($id)
    {
        $role = Role::find($id);
        $permission = Permission::get();
        $rolePermissions = DB::table('role_has_permissions')
            ->where('role_has_permissions.role_id', $id)
            ->pluck('role_has_permissions.permission_id', 'role_has_permissions.permission_id')
            ->all();

        return view('roles.edit', compact('role', 'permission', 'rolePermissions'));
    }

    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'name' => 'required',
            'permission' => 'required',
        ]);

        $role = Role::find($id);
        $role->name = $request->input('name');
        $role->save();

        $role->syncPermissions($this->idsDePermisos($request));

        return redirect()->route('roles.index')
            ->with('success', 'Role actualizado.');
    }

    /**
     * Los ids de permiso que llegan del formulario, como enteros.
     *
     * El casteo no es cosmético: el formulario los manda como texto y
     * spatie/laravel-permission v6 sólo trata un valor como id cuando es un
     * entero o un UUID. Un "12" lo interpreta como NOMBRE de permiso y lanza
     * PermissionDoesNotExist —un 500 al guardar—. Las versiones anteriores
     * usaban is_numeric() y por eso esto funcionaba antes de actualizar.
     *
     * @return array<int, int>
     */
    private function idsDePermisos(Request $request): array
    {
        return array_map('intval', (array) $request->input('permission', []));
    }

    public function destroy($id)
    {
        Role::find($id)->delete();

        return redirect()->route('roles.index')
            ->with('success', 'Role eliminado.');
    }
}
