<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Http\Request;

class HomeController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $hoy = Carbon::now();
        $ayer = $hoy->copy()->subDay();
        $fi  = ($hoy->day > 15)
            ? $hoy->copy()->startOfMonth()->toDateString()
            : $hoy->copy()->subMonthNoOverflow()->startOfMonth()->toDateString();
        $ff  = $ayer->toDateString();

        return view('home', compact('fi', 'ff'));
    }
}
