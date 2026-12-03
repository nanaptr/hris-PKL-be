<?php

namespace App\Http\Controllers;

use App\Services\EmployeeService;
use App\Services\UserService;
use App\Repositories\ContractRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use App\Models\Employee;
use App\Events\EmployeeCreated;
use App\Events\EmployeeUpdated;
use App\Events\EmployeeDeleted;
use App\Events\LeaveBalanceUpdated;
use App\Models\Contract;

class EmployeeController extends Controller
{
    protected $employeeService;
    protected $userService;
    protected $contractRepository;

    public function __construct(
        EmployeeService $employeeService,
        UserService $userService,
        ContractRepository $contractRepository
    ) {
        $this->employeeService = $employeeService;
        $this->userService = $userService;
        $this->contractRepository = $contractRepository;
    }

    public function index()
    {
        try {
            $perPage = request()->query('perPage', 10);
            $search = request()->query('search');

            $query = Employee::with(['position', 'division', 'user', 'contracts' => fn ($q) => $q->where('is_hidden', false)->orderByDesc('end_date')]);

            if ($search) {
                $search = strtolower($search);
                $query->where(function ($q) use ($search) {
                    $q->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%'])
                        ->orWhereRaw('LOWER(nik) LIKE ?', ['%' . $search . '%'])
                        ->orWhereHas('position', function ($q2) use ($search) {
                            $q2->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%']);
                        })
                        ->orWhereHas('division', function ($q3) use ($search) {
                            $q3->whereRaw('LOWER(name) LIKE ?', ['%' . $search . '%']);
                        });
                });
            } else {
                $query
                    ->join('positions', 'employees.position_id', '=', 'positions.id')
                    ->orderBy('positions.name', 'asc')
                    ->select('employees.*');
            }

            $employees = $query->paginate($perPage);
            // Login terakhir = token login terbaru akun tersebut (ditampilkan di halaman Pengguna & Peran)
            $lastLogin = \Illuminate\Support\Facades\DB::table('personal_access_tokens')
                ->where('tokenable_type', \App\Models\User::class)
                ->whereIn('tokenable_id', collect($employees->items())->pluck('user_id')->filter())
                ->groupBy('tokenable_id')->selectRaw('tokenable_id, max(created_at) as at')->pluck('at', 'tokenable_id');
            foreach ($employees->items() as $e) {
                $e->setAttribute('last_login_at', $lastLogin[$e->user_id] ?? null);
            }

            $totalKaryawan = Employee::whereHas('position', function ($query) {
                $query->whereNotIn('name', ['CEO', 'CMO', 'CCO']);
            })->count();

            return response()->json([
                'data' => $employees->items(),
                'current_page' => $employees->currentPage(),
                'last_page' => $employees->lastPage(),
                'per_page' => $employees->perPage(),
                'total' => $totalKaryawan,
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to fetch employees'], 500);
        }
    }

    public function list()
    {
        $user = auth()->user();
        $isHR = $user->employee->position->name === 'HR';

        $visible = \App\Support\AccessScope::employeeIds($user);

        $employees = Employee::select('id', 'name', 'position_id', 'division_id')
            ->with(['position:id,name', 'division:id,name'])
            ->when($visible !== null, fn ($q) => $q->whereIn('id', $visible))
            ->whereHas('position', function ($query) use ($isHR) {
                if ($isHR) {
                    $query->whereNotIn('name', ['HR', 'CEO', 'CMO', 'CCO']);
                } else {
                    $query->whereNotIn('name', ['CEO', 'CMO', 'CCO']);
                }
            })
            ->orderBy('name', 'ASC')
            ->get();

        return response()->json([
            'data' => $employees
        ]);
    }

    // Admin mengganti posisi dan/atau divisi karyawan
    public function updateAssignment(Request $request, $id)
    {
        $data = $request->validate([
            'position_id' => 'required|integer|exists:positions,id',
            'division_id' => 'nullable|integer|exists:divisions,id',
        ]);

        $employee = Employee::findOrFail($id);

        // Admin tidak boleh mencabut perannya sendiri (supaya tidak terkunci dari sistem)
        if ($employee->user_id === $request->user()->id) {
            $newPosition = \App\Models\Position::find($data['position_id']);
            if ($request->user()->role() === 'admin' && strtolower((string) $newPosition->name) !== 'admin') {
                return response()->json(['message' => 'Anda tidak dapat mengubah peran akun Anda sendiri dari Admin.'], 422);
            }
        }

        $employee->update(array_filter($data, fn ($v) => $v !== null));

        return response()->json([
            'status' => 'success',
            'message' => 'Peran karyawan diperbarui.',
            'data' => $employee->fresh()->load(['position', 'division']),
        ]);
    }

    // Direktori ringkas untuk semua pengguna yang login: nama, email, posisi, dan divisi
    public function directory()
    {
        $rows = Employee::with(['user:id,email', 'position:id,name', 'division:id,name'])
            ->get(['id', 'name', 'user_id', 'position_id', 'division_id'])
            ->map(fn ($e) => [
                'id' => $e->id,
                'name' => $e->name,
                'user' => ['email' => optional($e->user)->email],
                'position' => ['name' => optional($e->position)->name],
                'division' => ['name' => optional($e->division)->name],
            ])->values();

        return response()->json(['status' => 'success', 'data' => $rows]);
    }

    public function store(Request $request)
    {
        try {
            $actor = $request->user();
            // Hanya Admin yang boleh membuat akun Admin (sama dengan aturan /assignment dan sinkron dari data karyawan)
            $posName = strtolower((string) \App\Models\Position::whereKey($request->input('position_id'))->value('name'));
            if (in_array($posName, config('hris.roles.admin', ['admin']), true) && $actor->role() !== 'admin') {
                return response()->json(['message' => 'Hanya Admin yang boleh membuat akun Admin.'], 403);
            }
            $validated = $request->validate([
                'name'           => ['required', 'string', 'max:191', 'not_regex:/[<>"`{}\\\\]/'],
                // nik tidak diterima dari form: server yang membuat EMP-xxx
                'birth_date'     => 'nullable|date|before:today',
                'education'      => 'nullable|string|max:191',
                'address'        => 'nullable|string|max:1000',
                'place_of_birth' => 'nullable|string|max:255',
                'position_id'    => 'required|exists:positions,id',
                'division_id'    => 'required|exists:divisions,id',
                'join_date'      => 'required|date',
                'email'          => 'required|email:rfc,dns|unique:users,email',
                'password'       => 'required|min:6',
                'photo'          => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'employee_grade' => 'nullable|string|max:255',
                'level'          => 'nullable|string|max:255',
                'gender'         => 'nullable|in:Laki-Laki,Perempuan,other',
                'religion'       => 'nullable|string|max:191',
                'emergency_contact' => 'nullable|string|max:191',
                'npwp'           => 'nullable|string|max:20',
                'bpjs_tk'        => 'nullable|string|max:20',
                'bpjs_kesehatan' => 'nullable|string|max:20',
                'bank'           => 'nullable|string|max:191',
                'account_number' => 'nullable|string|max:20',
                'phone_number'   => 'nullable|string|max:15',
                'contract.contract_type' => 'nullable|in:PKWT,PKWTT',
                'contract.start_date'    => 'nullable|date',
                'contract.end_date'      => 'nullable|date|after:contract.start_date',
                'contract.description'   => 'nullable|string|max:500',
            ]);

            if (!in_array($actor->role(), ['hr', 'admin', 'c_level'], true)) {
                // Karyawan hanya boleh mengubah data diri non-struktural; posisi/divisi/saldo cuti hanya HR.
                $validated = array_diff_key($validated, array_flip(['position_id', 'division_id', 'join_date', 'sisa_cuti', 'nik', 'contract']));
            }

            $employeeData = array_merge($validated, [
                'contract' => $request->input('contract', [])
            ]);

            $employee = $this->employeeService->createEmployee($employeeData);
            $employee->refresh();
            event(new EmployeeCreated($employee));

            if (!$employee->contracts()->exists()) {
                $this->createDefaultContract($employee, $employeeData['contract']);
            }

            if ($request->hasFile('photo')) {
                $file = $request->file('photo');
                $filename = uniqid() . '_' . time() . '.' . $file->getClientOriginalExtension();
                $photoPath = $this->storeEmployeePhoto($employee, $file, $filename);
                $photo_url = $employee->photo ? ltrim(Storage::url('employee/profile/' . $filename), '/') : null;
                $employee->update(['photo' => $filename, 'photo_url' => $photo_url]);
            }

            $employee->refresh();
            $contract = $employee->contracts()->first();

            return response()->json([
                'message' => 'Employee and contract created successfully!',
                'data' => $employee,
                'contract' => $contract
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to create employee: ' . $e->getMessage()], 500);
        }
    }

    public function show($id)
    {
        try {
            // GEN-07: karyawan tidak boleh melihat data karyawan lain hanya dengan mengganti ID.
            if (!\App\Support\AccessScope::canViewEmployee(auth()->user(), $id)) {
                return response()->json(['error' => 'Forbidden'], 403);
            }

            $employee = $this->employeeService->getEmployeeByIdWithRelations($id);
            if (!$employee) {
                return response()->json(['error' => 'Employee not found'], 404);
            }

            \App\Services\ActivityLogger::read($employee);

            return response()->json([
                'data' => $employee,
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to fetch employee: ' . $e->getMessage()], 500);
        }
    }

    public function update(Request $request, $id)
    {
        try {
            $actor = auth()->user();
            $isOwner = $actor->employee && (int) $actor->employee->id === (int) $id;

            // HR dan Admin (halaman Pengguna & Peran) boleh mengubah data karyawan; karyawan hanya data dirinya
            if (!$actor->isHr() && $actor->role() !== 'admin' && !$isOwner) {
                return response()->json(['error' => 'Forbidden'], 403);
            }

            $validated = $request->validate([
                'name'           => ['nullable', 'string', 'max:191', 'not_regex:/[<>"`{}\\\\]/'],
                // nik (EMP-xxx) dibuat server saat karyawan ditambahkan dan tidak diubah lewat form
                'birth_date'     => 'nullable|date|before:today',
                'education'      => 'nullable|string|max:191',
                'address'        => 'nullable|string|max:1000',
                'place_of_birth' => 'nullable|string|max:255',
                'position_id'    => 'nullable|exists:positions,id',
                'division_id'    => 'nullable|exists:divisions,id',
                'join_date'      => 'nullable|date',
                'email'          => 'nullable|unique:users,email,' . $id,
                'password'       => 'nullable|min:6',
                'photo'          => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'employee_grade' => 'nullable|string|max:255',
                'level'          => 'nullable|string|max:255',
                'gender'         => 'nullable|in:Laki-Laki,Perempuan,other',
                'religion'       => 'nullable|string|max:191',
                'emergency_contact' => 'nullable|string|max:191',
                'npwp'           => 'nullable|string|max:20',
                'bpjs_tk'        => 'nullable|string|max:20',
                'bpjs_kesehatan' => 'nullable|string|max:20',
                'bank'           => 'nullable|string|max:191',
                'account_number' => 'nullable|string|max:20',
                'phone_number'   => 'nullable|string|max:15',
                'sisa_cuti'      => 'nullable|integer|min:0',
                'contract.contract_type' => 'nullable|in:PKWT,PKWTT',
                'contract.start_date'    => 'nullable|date',
                'contract.end_date'      => 'nullable|date|after:contract.start_date',
                'contract.description'   => 'nullable|string|max:500',
            ]);

            // Kolom yang boleh diubah tergantung peran: - email & kata sandi tidak lewat sini
            $drop = ['email', 'password'];
            if ($actor->role() !== 'admin') {
                $drop = array_merge($drop, ['position_id', 'division_id']);
            }
            if (!$actor->isHr() && $actor->role() !== 'admin') {
                // Data administrasi (NPWP, BPJS, rekening, grade/level) hanya diisi HR/Admin; data pribadi boleh diisi sendiri
                $drop = array_merge($drop, ['join_date', 'sisa_cuti', 'nik', 'contract', 'name',
                    'npwp', 'bpjs_tk', 'bpjs_kesehatan', 'bank', 'account_number', 'employee_grade', 'level']);
            }
            $validated = array_diff_key($validated, array_flip($drop));
            $canEditContract = $actor->isHr() || $actor->role() === 'admin';

            $employeeData = array_merge($validated, [
                'contract' => $canEditContract ? $request->input('contract', []) : []
            ]);

            // Simpan join_date sebelum update
            $employee = $this->employeeService->getEmployeeByIdWithRelations($id);
            if (!$employee) {
                return response()->json(['error' => 'Employee not found'], 404);
            }
            $originalJoinDate = $employee->join_date;

            // Update employee
            $employee = $this->employeeService->updateEmployee($id, $employeeData);

            $user = $employee->user;
            if ($user) {
                if (!empty($validated['email'])) {
                    $user->email = $validated['email'];
                }
                if (!empty($validated['password'])) {
                    $user->password = \Illuminate\Support\Facades\Hash::make($validated['password']);
                }
                $user->save();
            }
            // Tanggal masuk berubah: tanggal mulai kontrak ikut; tanggal akhir dipertahankan kecuali jadi tidak masuk akal
            $latest = $employee->contracts()->where('is_hidden', false)->orderByDesc('end_date')->first();
            if (!empty($validated['join_date']) && $originalJoinDate != $validated['join_date'] && $latest) {
                $start = \Carbon\Carbon::parse($validated['join_date']);
                $upd = ['start_date' => $start];
                if (\Carbon\Carbon::parse($latest->end_date)->lte($start)) {
                    $upd['end_date'] = $start->copy()->addYear();
                }
                $latest->update($upd);
                event(new \App\Events\ContractUpdated($latest));
            }

            // Status kepegawaian & akhir kontrak dari HR/Admin
            $c = $employeeData['contract'];
            if (is_array($c) && !empty($c['contract_type'])) {
                $type = strtoupper($c['contract_type']);
                $start = $c['start_date'] ?? ($latest->start_date ?? $employee->join_date);
                if ($type === 'PKWT' && empty($c['end_date'])) {
                    return response()->json(['message' => 'Tanggal akhir kontrak wajib diisi untuk karyawan kontrak (PKWT).'], 422);
                }
                // PKWTT tidak punya akhir kontrak (kolom wajib diisi, diabaikan oleh perhitungan tenor)
                $end = $type === 'PKWTT' ? ($latest->end_date ?? \Carbon\Carbon::parse($start)->addYears(50)) : $c['end_date'];
                if ($latest) {
                    $latest->update(['contract_type' => $type, 'start_date' => $start, 'end_date' => $end]);
                    event(new \App\Events\ContractUpdated($latest));
                } else {
                    $this->createDefaultContract($employee, ['contract_type' => $type, 'start_date' => $start, 'end_date' => $end]);
                }
            }

            if ($request->hasFile('photo')) {
                if ($employee->photo && Storage::disk('public')->exists('employee/profile/' . $employee->photo)) {
                    Storage::disk('public')->delete('employee/profile/' . $employee->photo);
                }

                $file = $request->file('photo');
                $filename = uniqid() . '_' . time() . '.' . $file->getClientOriginalExtension();
                $photoPath = $this->storeEmployeePhoto($employee, $file, $filename);
                $photo_url = $employee->photo ? ltrim(Storage::url('employee/profile/' . $filename), '/') : null;
                $employee->update(['photo' => $filename, 'photo_url' => $photo_url]);
            }

            $employee->refresh();
            event(new EmployeeUpdated($employee));
            $contract = $employee->contracts()->where('is_hidden', false)->first();

            return response()->json([
                'message' => 'Employee updated successfully!',
                'data' => $employee,
                'contract' => $contract
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['error' => 'Employee not found'], 404);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to update employee: ' . $e->getMessage()], 500);
        }
    }

    public function updateSisaCuti(Request $request, $id)
    {
        try {
            $validated = $request->validate([
                'sisa_cuti' => 'required|integer|min:0',
            ]);

            $employee = $this->employeeService->getEmployeeByIdWithRelations($id);

            if (!$employee) {
                return response()->json(['error' => 'Employee not found'], 404);
            }

            $employee->update(['sisa_cuti' => $validated['sisa_cuti']]);

            return response()->json([
                'message' => 'Sisa cuti updated successfully!',
                'data' => $employee,
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to update sisa cuti: ' . $e->getMessage()], 500);
        }
    }

    public function updateAllSisaCuti(Request $request)
    {
        try {
            $validated = $request->validate([
                'sisa_cuti' => 'required|integer|min:1',
            ]);

            $employees = Employee::all();

            foreach ($employees as $employee) {
                $newSisaCuti = $employee->sisa_cuti - $validated['sisa_cuti'];
                $newSisaCuti = max(0, $newSisaCuti);

                $employee->update([
                    'sisa_cuti' => $newSisaCuti
                ]);
            }

            event(new LeaveBalanceUpdated($validated['sisa_cuti']));

            return response()->json([
                'message' => 'All sisa cuti updated successfully!',
                'data' => $employees,
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to update all sisa cuti: ' . $e->getMessage()], 500);
        }
    }

    public function updatePhoto($id, Request $request)
    {
        try {
            $actor = auth()->user();
            if (!$actor->isHr() && (!$actor->employee || (int) $actor->employee->id !== (int) $id)) {
                return response()->json(['error' => 'Forbidden'], 403);
            }

            if ($request->boolean('remove_photo')) {
                $employee = $this->employeeService->getEmployeeByIdWithRelations($id);

                if (!$employee) {
                    return response()->json(['error' => 'Employee not found'], 404);
                }

                // Remove the existing photo if exists
                if ($employee->photo && Storage::disk('public')->exists('employee/profile/' . $employee->photo)) {
                    Storage::disk('public')->delete('employee/profile/' . $employee->photo);
                }

                $employee->update(['photo' => null, 'photo_url' => null]);

                event(new EmployeeUpdated($employee));

                return response()->json([
                    'message' => 'Photo removed successfully!',
                    'data' => [
                        'photo' => null,
                        'photo_url' => null,
                    ]
                ], 200);
            }

            // Validate photo upload
            $validated = $request->validate([
                'photo' => 'required|image|mimes:jpeg,png,jpg,gif|max:2048',
            ]);

            $employee = $this->employeeService->getEmployeeByIdWithRelations($id);

            if (!$employee) {
                return response()->json(['error' => 'Employee not found'], 404);
            }

            // Delete existing photo
            if ($employee->photo && Storage::disk('public')->exists('employee/profile/' . $employee->photo)) {
                Storage::disk('public')->delete('employee/profile/' . $employee->photo);
            }

            // Check if photo is successfully uploaded
            if (!$request->hasFile('photo')) {
                return response()->json(['error' => 'No photo file was uploaded'], 400);
            }

            $file = $request->file('photo');
            if (!$file->isValid()) {
                return response()->json(['error' => 'Invalid file upload: ' . $file->getErrorMessage()], 400);
            }

            $filename = uniqid() . '_' . time() . '.' . $file->getClientOriginalExtension();
            $photoPath = $this->storeEmployeePhoto($employee, $file, $filename);
            $photo_url = ltrim(Storage::url('employee/profile/' . $filename), '/');
            $employee->update(['photo' => $filename, 'photo_url' => $photo_url]);

            event(new EmployeeUpdated($employee));

            return response()->json([
                'message' => 'Photo updated successfully!',
                'data' => [
                    'photo' => $filename,
                    'photo_url' => $photo_url,
                ]
            ], 200);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['error' => $e->errors()], 422);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Failed to update photo: ' . $e->getMessage()], 500);
        }
    }

    public function destroy($id)
    {
        try {
            DB::beginTransaction();

            $employee = $this->employeeService->getEmployeeByIdWithRelations($id);
            if (!$employee) {
                return response()->json(['message' => 'Employee not found.'], 404);
            }

            $this->contractRepository->deleteByEmployeeId($id);

            if ($employee->photo && Storage::disk('public')->exists('employee/profile/' . $employee->photo)) {
                Storage::disk('public')->delete('employee/profile/' . $employee->photo);
            }

            $this->employeeService->deleteEmployee($id);

            DB::commit();

            event(new EmployeeDeleted($id));

            return response()->json(['message' => 'Employee deleted successfully.'], 200);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => 'Failed to delete employee: ' . $e->getMessage()], 500);
        }
    }

    private function createDefaultContract($employee, array $contractData = [])
    {
        $startDate = $contractData['start_date'] ?? $employee->join_date;
        $endDate = $contractData['end_date'] ?? date('Y-m-d', strtotime($startDate . ' +1 year'));

        return $employee->contracts()->create([
            'contract_type' => $contractData['contract_type'] ?? 'PKWT',
            'start_date' => $startDate,
            'end_date' => $endDate,
            'description' => $contractData['description'] ?? 'Default contract description.',
        ]);
    }

    private function storeEmployeePhoto($employee, $photo, $filename)
    {
        if (!$photo) {
            return null;
        }

        $path = 'employee/profile';
        if (!Storage::disk('public')->exists($path)) {
            Storage::disk('public')->makeDirectory($path);
        }

        $filePath = $path . '/' . $filename;
        Storage::disk('public')->put($filePath, file_get_contents($photo));

        return $filePath;
    }
}
