<?php

namespace App\Http\Controllers;

use App\Support\PlanCatalog;
use Illuminate\View\View;

class WelcomeController extends Controller
{
    public function index(): View
    {
        return view('welcome', [
            'planos' => PlanCatalog::ensureCommercialPlans(),
        ]);
    }
}
