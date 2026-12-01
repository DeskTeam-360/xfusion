<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

class CompanyGroupController extends Controller
{
    /** Groups live inside their company now (Company detail > Groups); an old bookmark lands on the companies. */
    public function index()
    {
        return redirect()->route('company.index');
    }

    public function create()
    {
        return view('admin.company-group.create');
    }

    public function edit(string $id)
    {
        return view('admin.company-group.edit', compact('id'));
    }
}
