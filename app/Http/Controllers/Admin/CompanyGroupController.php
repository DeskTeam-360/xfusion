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

    /** Delete a group (its members are unlinked by the model) and return to its company. */
    public function destroy(string $id)
    {
        $group = \App\Models\CompanyGroup::findOrFail($id);
        $companyId = $group->company_id;
        $title = $group->title;
        $group->delete();

        return redirect()->route('company.show-detail', $companyId)
            ->with('swal', ['icon' => 'success', 'title' => 'The group "' . $title . '" was deleted.', 'timeout' => 5000]);
    }
}
