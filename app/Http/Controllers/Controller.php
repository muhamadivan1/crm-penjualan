<?php

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    // $this->authorize('update', $deal) -> memanggil Policy, gagal = 403
    use AuthorizesRequests;
}
