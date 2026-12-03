<?php

namespace App\Services;

use App\Repositories\PositionRepository;

class PositionService
{
   protected $positionRepository;

   public function __construct(PositionRepository $positionRepository)
   {
      $this->positionRepository = $positionRepository;
   }

   // Mendapatkan semua data posisi
   public function getAllPositions()
   {
      return $this->positionRepository->getAll();
   }

   // Membuat posisi baru
   public function createPosition(array $data)
   {
      return $this->positionRepository->create($data);
   }

   // Mendapatkan detail posisi berdasarkan ID
   public function getPositionById($id)
   {
      return $this->positionRepository->findById($id);
   }

   // Memperbarui data posisi
   public function updatePosition($id, array $data)
   {
      return $this->positionRepository->update($id, $data);
   }

   // Menghapus posisi
   public function deletePosition($id)
   {
      return $this->positionRepository->delete($id);
   }
}
