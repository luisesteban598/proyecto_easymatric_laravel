<?php

namespace App\Http\Controllers;

use App\Models\Requirement;
use Illuminate\Http\Request;

class RequirementController extends Controller
{
    //
    public function index(){

        $requirements=Requirement::all();

        return response()->json($requirements);


    }

    public function salida(Request $request){
        $this->authorizeAdminOrRector($request);
       //si se le pone el  return Requirement::create($request->all()); muestra los datos escritos
        $requirements=Requirement::create($request->all());
        return response()->json($requirements);

    }

    public function store(Request $request)
    {
        return $this->salida($request);
    }



    public function show ($id){

     $requirements=Requirement::find($id);
       return response()->json($requirements);

    }

    public function update(Request $request, Requirement $requirements){
        $this->authorizeAdminOrRector($request);
    //metodo mas sencillo sin nesecidad de poner todo lo que pertenece a esa tabla
        $requirements->update($request->all());

        return response()->json($requirements);
    }

     
      //Destroy se encuentra el registro para luego eliminarlo..
    public function destroy(Request $request, Requirement $requirements) {
        $this->authorizeAdminOrRector($request);
        $requirements->delete();
        return response()->json($requirements);
    }
}
