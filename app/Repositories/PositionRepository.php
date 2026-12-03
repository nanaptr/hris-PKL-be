<?php

namespace App\Repositories;

use App\Models\Position;

class PositionRepository
{
   protected $model;

   public function __construct(Position $position)
   {
      $this->model = $position;
   }

   // Mendapatkan semua data posisi
   public function getAll()
   {
      return $this->model->all();
   }

   // Membuat posisi baru
   public function create(array $data)
   {
      return $this->model->create($data);
   }

   // Mendapatkan detail posisi berdasarkan ID
   public function findById($id)
   {
      return $this->model->findOrFail($id);
   }

   // Memperbarui data posisi
   public function update($id, array $data)
   {
      $position = $this->model->findOrFail($id);
      $position->update($data);
      return $position;
   }

   // Menghapus posisi
   public function delete($id)
   {
      $position = $this->model->findOrFail($id);
      return $position->delete();
   }
}
