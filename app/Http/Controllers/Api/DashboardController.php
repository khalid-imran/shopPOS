<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\DashboardService;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard, Tenant $tenant)
    {
        $params = $request->validate([
            'range' => ['nullable', Rule::in(['today', 'yesterday', 'last_7_days', 'this_month', 'last_month', 'this_year', 'custom'])],
            'from' => ['nullable', 'date', 'required_if:range,custom'],
            'to' => ['nullable', 'date', 'required_if:range,custom'],
            'category_id' => ['nullable', 'integer'],
            'brand_id' => ['nullable', 'integer'],
            'payment_method' => ['nullable', Rule::in(['cash', 'card', 'bkash', 'nagad', 'rocket', 'mobile'])],
        ]);

        return $dashboard->build($tenant->shop(), $params);
    }
}
