<?php

namespace App\Http\Controllers;

use App\Services\PositionService;
use Illuminate\Http\Request;

class PositionController extends Controller
{
    protected $positionService;

    public function __construct(PositionService $positionService)
    {
        $this->positionService = $positionService;
    }

    // Menampilkan daftar posisi
    public function index()
    {
        $positions = $this->positionService->getAllPositions();
        return response()->json($positions);
    }

    // Menambahkan posisi baru
    public function store(Request $request)
    {
        $validatedData = $request->validate([
            'name' => 'required|string|max:255',
        ]);

        $position = $this->positionService->createPosition($validatedData);
        return response()->json($position, 201);
    }

    // Menampilkan detail posisi berdasarkan ID
    public function show($id)
    {
        $position = $this->positionService->getPositionById($id);
        return response()->json($position);
    }

    // Memperbarui data posisi
    public function update(Request $request, $id)
    {
        $validatedData = $request->validate([
            'name' => 'sometimes|required|string|max:255',
        ]);

        $position = $this->positionService->updatePosition($id, $validatedData);
        return response()->json($position);
    }

    // Menghapus posisi
    public function destroy($id)
    {
        $this->positionService->deletePosition($id);
        return response()->json(['message' => 'Position deleted successfully']);
    }
}
