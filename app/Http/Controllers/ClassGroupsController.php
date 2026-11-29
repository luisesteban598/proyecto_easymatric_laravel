<?php

namespace App\Http\Controllers;

use App\Models\Class_Groups;
use App\Models\Campuse;
use App\Models\Grade_level;
use App\Models\Academic_Year;
use Illuminate\Http\Request;

class ClassGroupsController extends Controller
{
    public function index()
    {
        $classGroups = Class_Groups::all();
        return response()->json($classGroups);
    }


    public function store(Request $request)
    {
        $this->authorizeAdminOrRector($request);
        $classGroups = Class_Groups::create($request->all());
        return response()->json($classGroups);
    }

    public function show($id)
    {
        $classGroups = Class_Groups::find($id);
        return response()->json($classGroups);
    }


    public function update(Request $request, Class_Groups $classGroup)
    {
        $this->authorizeAdminOrRector($request);
        $classGroup->update($request->all());
        return response()->json($classGroup);
    }

    public function destroy(Request $request, Class_Groups $classGroup)
    {
        $this->authorizeAdminOrRector($request);
        $classGroup->delete();
        return response()->json($classGroup);
    }
}