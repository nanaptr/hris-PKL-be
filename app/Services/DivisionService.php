<?php

namespace App\Services;

use App\Repositories\DivisionRepository;

class DivisionService
{
   protected $divisionRepository;

   public function __construct(DivisionRepository $divisionRepository)
   {
      $this->divisionRepository = $divisionRepository;
   }

   // Mendapatkan semua data divisi
   public function getAllDivisions()
   {
      return $this->divisionRepository->getAll();
   }

   // Membuat divisi baru
   public function createDivision(array $data)
   {
      return $this->divisionRepository->create($data);
   }

   // Mendapatkan detail divisi berdasarkan ID
   public function getDivisionById($id)
   {
      return $this->divisionRepository->findById($id);
   }

   // Memperbarui data divisi
   public function updateDivision($id, array $data)
   {
      return $this->divisionRepository->update($id, $data);
   }

   // Menghapus divisi
   public function deleteDivision($id)
   {
      return $this->divisionRepository->delete($id);
   }
}
