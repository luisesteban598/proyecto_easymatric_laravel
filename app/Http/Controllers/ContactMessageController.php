<?php

namespace App\Http\Controllers;

use App\Models\Contact_Message;
use App\Models\UserSystem;
use Illuminate\Http\Request;

class ContactMessageController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdminOrRector($request);
        $contactMessages = Contact_Message::all();
        return response()->json($contactMessages);
    }

    public function store(Request $request)
    {
        $contactMessages = Contact_Message::create($request->all());
        return response()->json($contactMessages);
    }

    public function show(Request $request, $id)
    {
        $this->authorizeAdminOrRector($request);
        $contactMessages = Contact_Message::find($id);
        return response()->json($contactMessages);
    }


    public function update(Request $request, Contact_Message $contactMessages)
    {
        $this->authorizeAdminOrRector($request);
        $contactMessages->update($request->all());
        return response()->json($contactMessages);
    }

    public function destroy(Request $request, Contact_Message $contactMessages)
    {
        $this->authorizeAdminOrRector($request);
        $contactMessages->delete();
        return response()->json($contactMessages);
    }
}