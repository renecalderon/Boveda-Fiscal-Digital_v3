<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Models\User;
use App\Models\Sucursal;
use Illuminate\Foundation\Auth\RegistersUsers;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

use Spatie\Permission\Models\Role;

class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;

    protected $redirectTo = '/home'; // Redirigir después del registro

    #protected $redirectTo = RouteServiceProvider::HOME;

    public function __construct()
    {
        $this->middleware('guest');
    }

    protected function validator(array $data)
    {
        return Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'apellido_paterno' => ['required', 'string', 'max:255'],
            'apellido_materno' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            #'password' => ['required', 'string', 'min:8', 'confirmed'],
            'password' => [
            'required',
            'string',
            'min:8', // Mínimo 8 caracteres
            'regex:/[a-z]/', // Al menos una letra minúscula
            'regex:/[A-Z]/', // Al menos una letra mayúscula
            'regex:/[0-9]/', // Al menos un número
            'confirmed', // Confirmación de contraseña
        ],
        ]);
    }

    protected function create(array $data)
    {        
        // Crear el usuario        
        $user = User::create([
            'name' => $data['name'],
            'apellido_paterno' => $data['apellido_paterno'],
            'apellido_materno' => $data['apellido_materno'],
            'celular' => $data['celular'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);

        // Asignar automáticamente el rol de "Proveedor"
        $user->assignRole('Proveedor');

        // Permitir que pueda cargar facturas a todas las sucursales
        $sucursales = Sucursal::pluck('id')->toArray(); // Obtener todas las sucursales
        $user->sucursales()->sync($sucursales); // Asignar todas las sucursales al usuario

        return $user;
    }
}
