<?php

namespace App\Http\Controllers;

use App\Models\Academic_Year;
use App\Models\Institution;
use Illuminate\Http\Request;

class AcademicYearController extends Controller
{
    public function index()
    {

        $academic_years = Academic_Year::all();

        return response()->json($academic_years);
    }

    public function store(Request $request)
    {
        $this->authorizeAdminOrRector($request);
        $academic_years = Academic_Year::create($request->all());
        return response()->json($academic_years);
    }

    public function show($id)
    {

        $academic_years = Academic_Year::find($id);
        return response()->json($academic_years);
    }

    public function update(Request $request, Academic_Year $academic_year)
    {
        $this->authorizeAdminOrRector($request);
        $academic_year->update($request->all());
        return response()->json($academic_year);
    }

    public function destroy(Request $request, Academic_Year $academic_year)
    {
        $this->authorizeAdminOrRector($request);
        $academic_year->delete();
        return response()->json($academic_year);
    }
}
