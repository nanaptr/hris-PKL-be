<?php

namespace App\Repositories;

use App\Models\Division;

class DivisionRepository
{
   protected $model;

   public function __construct(Division $division)
   {
      $this->model = $division;
   }

   // Mendapatkan semua data divisi
   public function getAll()
   {
      return $this->model->all();
   }

   // Membuat divisi baru
   public function create(array $data)
   {
      return $this->model->create($data);
   }

   // Mendapatkan detail divisi berdasarkan ID
   public function findById($id)
   {
      return $this->model->findOrFail($id);
   }

   // Memperbarui data divisi
   public function update($id, array $data)
   {
      $division = $this->model->findOrFail($id);
      $division->update($data);
      return $division;
   }

   // Menghapus divisi
   public function delete($id)
   {
      $division = $this->model->findOrFail($id);
      return $division->delete();
   }
}
