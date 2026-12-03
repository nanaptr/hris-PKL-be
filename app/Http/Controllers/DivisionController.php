<?php

namespace App\Http\Controllers;

use App\Services\DivisionService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DivisionController extends Controller
{
    protected $divisionService;

    public function __construct(DivisionService $divisionService)
    {
        $this->divisionService = $divisionService;
    }

    public function index()
    {
        $divisions = $this->divisionService->getAllDivisions();
        return response()->json($divisions);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|unique:divisions,name',
        ]);

        $division = $this->divisionService->createDivision($request->all());
        return response()->json($division, Response::HTTP_CREATED);
    }

    public function show($id)
    {
        $division = $this->divisionService->getDivisionById($id);
        return response()->json($division);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string|unique:divisions,name,' . $id,
        ]);

        $division = $this->divisionService->updateDivision($id, $request->all());
        return response()->json($division);
    }

    public function destroy($id)
    {
        $this->divisionService->deleteDivision($id);
        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
