<?php

namespace App\Http\Livewire;

use App\Models\Vehiculo;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Vehiculos extends Component
{
    use WithPagination;
    protected $paginationTheme = 'bootstrap';
    public $keyWord;
    public $sucursal_id;
    public function render()
    {
        $keyWord = '%'.$this->keyWord .'%';
        return view('livewire.vehiculos.view', [
            'vehiculos' => Vehiculo::
                latest()
                ->orderBy('updated_at', 'DESC')
                ->where('vin', 'LIKE', $keyWord)
                ->where('sucursal_id', Auth::user()->sucursal_id)
                ->paginate(10),
        ]);
    }
}
