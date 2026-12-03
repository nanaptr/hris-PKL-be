<?php 
namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Asset extends Model
{
    use HasFactory;

    protected $table = 'assets';
    protected $primaryKey = 'id_asset';
    public $timestamps = true;

    protected $fillable = [
        'employee_id',
        'berita_acara',
        'nama_barang',
        'jenis_barang',
        'spesifikasi',
        'jumlah_barang',
        'tanggal_terima',
        'id_karyawan',
        'id_karyawan_penerima',
        'status',
        'gambar_barang', 
        'reject_reason',
        'photo_url',
    ];

    /**
     * Relasi ke tabel karyawan sebagai pemilik aset
     */
    public function karyawan()
    {
        return $this->belongsTo(Employee::class, 'id_karyawan', 'id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id', 'id');
    }

    /**
     * Relasi ke tabel karyawan sebagai penerima aset 
     */
    public function karyawanPenerima()
    {
        return $this->belongsTo(Employee::class, 'id_karyawan_penerima', 'id')->withDefault();
    }
}
