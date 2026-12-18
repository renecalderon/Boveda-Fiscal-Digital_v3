<?php

namespace App\Http\Livewire;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Users extends Component
{
    use WithPagination;
    protected $paginationTheme = 'bootstrap';
    public $keyWord, $name;
    public function render()
    {
        $keyWord = '%'.$this->keyWord .'%';

        return view('livewire.users.view', [
            'users' => User::with('sucursales')
                        ->latest()
						->orWhere('name', 'LIKE', $keyWord)
						//->orWhere('apellidopaterno', 'LIKE', $keyWord)
						//->orWhere('apellidomaterno', 'LIKE', $keyWord)
						->orWhere('email', 'LIKE', $keyWord)
                        #->where('sucursal_id', Auth::user()->sucursal_id)
						->paginate(5),
            //'sucursales' => Sucursal::all(),
            //'talleres' => Taller::all(),
            //'roles' => Role::all(),
            //'perfiles' => Perfil::all(),
            //'permisos' => Permission::all(),
        ]);
    }
}
