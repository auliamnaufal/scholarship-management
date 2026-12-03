<?php

namespace App\Http\Controllers\Coordinator;

use App\Http\Controllers\Controller;
use Illuminate\View\View;

class WarehouseController extends Controller
{
    public function index(): View
    {
        return view('coordinator.warehouse');
    }
}
