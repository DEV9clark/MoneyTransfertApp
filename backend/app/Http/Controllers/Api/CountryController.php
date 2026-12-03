<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Country;

class CountryController extends Controller
{
    public function index()
    {
        return response()->json(Country::active()->orderBy('name')->get(Country::PUBLIC_FIELDS));
    }
}
