<?php

namespace App\Http\Controllers;

use App\Support\PayrollService;
use App\Support\TerTable;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

// Gaji & payroll
class PayrollController extends Controller
{
    private function role(Request $r): string
    {
        return $r->user()->role();
    }

    private function items(int $payrollId)
    {
        return DB::table('payroll_items as i')
            ->join('employees as e', 'e.id', '=', 'i.employee_id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('positions as p', 'p.id', '=', 'e.position_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'e.division_id')
            ->where('i.payroll_id', $payrollId)
            ->orderBy('e.name')
            ->get(['i.*', 'e.name', 'u.email', 'p.name as position', 'd.name as division']);
    }

    private function summary(object $p): array
    {
        $t = DB::table('payroll_items')->where('payroll_id', $p->id)
            ->selectRaw('count(*) as employees, coalesce(sum(gross),0) as gross, coalesce(sum(net),0) as net, count(paid_at) as paid_count')->first();

        return [
            'id' => $p->id, 'period' => $p->period, 'status' => $p->status, 'payDate' => $p->pay_date,
            'generatedAt' => $p->generated_at, 'approvedAt' => $p->approved_at, 'paidAt' => $p->paid_at,
            'employees' => (int) $t->employees, 'paidCount' => (int) $t->paid_count,
            'totalGross' => (int) $t->gross, 'totalNet' => (int) $t->net,
        ];
    }

    private function slip(object $i): array
    {
        return [
            'id' => $i->id, 'employeeId' => $i->employee_id, 'name' => $i->name ?? null, 'email' => $i->email ?? null,
            'position' => $i->position ?? null, 'division' => $i->division ?? null,
            'baseSalary' => (int) $i->base_salary, 'allowance' => (int) $i->allowance, 'bonus' => (int) $i->bonus,
            'overtime' => (int) $i->overtime, 'gross' => (int) $i->gross,
            'absentDays' => (float) $i->absent_days, 'absentDaysOverride' => $i->absent_days_override !== null ? (float) $i->absent_days_override : null,
            'absentDeduction' => (int) $i->absent_deduction,
            'bpjsKesehatan' => (int) $i->bpjs_kesehatan, 'bpjsJht' => (int) $i->bpjs_jht, 'bpjsJp' => (int) $i->bpjs_jp,
            'ptkpStatus' => $i->ptkp_status, 'terRate' => (float) $i->ter_rate, 'pph21' => (int) $i->pph21,
            'loanDeduction' => (int) $i->loan_deduction, 'otherDeduction' => (int) $i->other_deduction,
            'net' => (int) $i->net, 'bank' => $i->bank, 'accountNumber' => $i->account_number,
            'note' => $i->note, 'paidAt' => $i->paid_at,
        ];
    }

    // Gaji karyawan (HR)

    public function salaries(): JsonResponse
    {
        $rows = DB::table('employees as e')
            ->leftJoin('employee_salaries as s', 's.employee_id', '=', 'e.id')
            ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('positions as p', 'p.id', '=', 'e.position_id')
            ->leftJoin('divisions as d', 'd.id', '=', 'e.division_id')
            ->orderBy('e.name')
            ->get(['e.id', 'e.name', 'e.bank', 'e.account_number', 'e.npwp', 'u.email', 'p.name as position', 'd.name as division',
                's.base_salary', 's.fixed_allowance', 's.ptkp_status', 's.updated_at']);

        return response()->json(['data' => $rows->map(fn ($r) => [
            'employeeId' => $r->id, 'name' => $r->name, 'email' => $r->email, 'position' => $r->position, 'division' => $r->division,
            'bank' => $r->bank, 'accountNumber' => $r->account_number, 'npwp' => $r->npwp,
            'baseSalary' => (int) ($r->base_salary ?? 0), 'fixedAllowance' => (int) ($r->fixed_allowance ?? 0),
            'ptkpStatus' => $r->ptkp_status ?? 'TK/0', 'updatedAt' => $r->updated_at,
        ]), 'ptkpOptions' => TerTable::statuses()]);
    }

    public function saveSalary(Request $request, int $employeeId): JsonResponse
    {
        $v = $request->validate([
            'baseSalary' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'fixedAllowance' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'ptkpStatus' => ['sometimes', 'in:' . implode(',', TerTable::statuses())],
            'bank' => ['sometimes', 'nullable', 'string', 'max:50'],
            'accountNumber' => ['sometimes', 'nullable', 'regex:/^[0-9]{5,25}$/'],
        ], ['accountNumber.regex' => 'Nomor rekening hanya angka, 5 sampai 25 digit.']);
        $emp = DB::table('employees')->leftJoin('users', 'users.id', '=', 'employees.user_id')
            ->where('employees.id', $employeeId)->first(['employees.id', 'users.email']);
        abort_unless($emp, 404, 'Karyawan tidak ditemukan.');

        $row = ['base_salary' => $v['baseSalary'], 'updated_by' => $request->user()->id, 'updated_at' => now()];
        if (isset($v['fixedAllowance'])) {
            $row['fixed_allowance'] = $v['fixedAllowance'];
        }
        if (isset($v['ptkpStatus'])) {
            $row['ptkp_status'] = $v['ptkpStatus'];
        }
        // Rekening tersimpan di data karyawan (dipakai slip dan halaman Finance)
        $acc = [];
        if (array_key_exists('bank', $v)) { $acc['bank'] = $v['bank'] ?: null; }
        if (array_key_exists('accountNumber', $v)) { $acc['account_number'] = $v['accountNumber'] ?: null; }
        if ($acc) { DB::table('employees')->where('id', $employeeId)->update($acc + ['updated_at' => now()]); }
        if (DB::table('employee_salaries')->where('employee_id', $employeeId)->exists()) {
            DB::table('employee_salaries')->where('employee_id', $employeeId)->update($row);
        } else {
            DB::table('employee_salaries')->insert($row + ['employee_id' => $employeeId, 'created_at' => now()]);
        }
        if ($emp->email) {
            PayrollService::syncSalaryRecord($emp->email, (int) $v['baseSalary']);
        }

        return response()->json(['status' => 'success']);
    }

    // Payroll bulanan

    public function index(Request $request): JsonResponse
    {
        $q = DB::table('payrolls')->orderByDesc('period');
        if ($this->role($request) === 'finance') {
            $q->whereIn('status', ['approved', 'paid']); // Finance tidak melihat draft
        }

        return response()->json(['data' => $q->get()->map(fn ($p) => $this->summary($p))]);
    }

    public function show(Request $request, string $period): JsonResponse
    {
        $p = DB::table('payrolls')->where('period', $period)->first();
        abort_unless($p, 404, 'Payroll periode ini belum dibuat.');
        abort_if($this->role($request) === 'finance' && $p->status === 'draft', 403, 'Payroll masih draft, belum disetujui HR.');

        return response()->json([
            'payroll' => $this->summary($p),
            'items' => $this->items($p->id)->map(fn ($i) => $this->slip($i)),
        ]);
    }

    public function generate(Request $request): JsonResponse
    {
        $v = $request->validate([
            'period' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'reset' => ['sometimes', 'boolean'], // true: kosongkan bonus/potongan/alpa manual/catatan
        ]);
        $p = PayrollService::generate($v['period'], (bool) ($v['reset'] ?? false));

        return response()->json(['status' => 'success', 'payroll' => $this->summary($p)]);
    }

    public function updateItem(Request $request, int $id): JsonResponse
    {
        $item = DB::table('payroll_items')->find($id);
        abort_unless($item, 404);
        $p = DB::table('payrolls')->find($item->payroll_id);
        abort_if($p->status !== 'draft', 422, 'Payroll sudah disetujui, tidak bisa diubah.');

        $v = $request->validate([
            'bonus' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'otherDeduction' => ['sometimes', 'integer', 'min:0', 'max:1000000000'],
            'absentDaysOverride' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:31'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        $upd = [];
        if (array_key_exists('bonus', $v)) $upd['bonus'] = $v['bonus'];
        if (array_key_exists('otherDeduction', $v)) $upd['other_deduction'] = $v['otherDeduction'];
        if (array_key_exists('absentDaysOverride', $v)) $upd['absent_days_override'] = $v['absentDaysOverride'];
        if (array_key_exists('note', $v)) $upd['note'] = $v['note'];
        DB::table('payroll_items')->where('id', $id)->update($upd + ['updated_at' => now()]);
        PayrollService::recalcItem($id);

        return response()->json(['status' => 'success', 'item' => $this->slip(DB::table('payroll_items')->find($id))]);
    }

    public function approve(Request $request, string $period): JsonResponse
    {
        $p = DB::table('payrolls')->where('period', $period)->first();
        abort_unless($p, 404);
        abort_if($p->status !== 'draft', 422, 'Payroll ini sudah disetujui.');
        abort_unless(DB::table('payroll_items')->where('payroll_id', $p->id)->exists(), 422, 'Belum ada karyawan bergaji pada payroll ini.');
        $minus = $this->items($p->id)->filter(fn ($i) => (int) $i->net < 0)->pluck('name');
        abort_if($minus->isNotEmpty(), 422, 'Gaji bersih minus untuk: ' . $minus->implode(', ') . '. Kurangi potongan lain atau koreksi hari tidak hadir dulu.');
        DB::table('payrolls')->where('id', $p->id)->update([
            'status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => now(), 'updated_at' => now(),
        ]);

        return response()->json(['status' => 'success']);
    }

    public function pay(Request $request, string $period): JsonResponse
    {
        $p = DB::table('payrolls')->where('period', $period)->first();
        abort_unless($p, 404);
        abort_if($p->status === 'draft', 422, 'Payroll belum disetujui HR.');
        $ids = DB::table('payroll_items')->where('payroll_id', $p->id)->whereNull('paid_at')->pluck('id')->all();
        DB::table('payroll_items')->whereIn('id', $ids)
            ->update(['paid_at' => now(), 'paid_by' => $request->user()->id, 'updated_at' => now()]);
        PayrollService::refreshPaidStatus($p->id, $request->user()->id);
        PayrollService::emailPaid($ids);

        return response()->json(['status' => 'success']);
    }

    public function payItem(Request $request, int $id): JsonResponse
    {
        $item = DB::table('payroll_items')->find($id);
        abort_unless($item, 404);
        $p = DB::table('payrolls')->find($item->payroll_id);
        abort_if($p->status === 'draft', 422, 'Payroll belum disetujui HR.');
        $was = $item->paid_at === null;
        DB::table('payroll_items')->where('id', $id)->whereNull('paid_at')
            ->update(['paid_at' => now(), 'paid_by' => $request->user()->id, 'updated_at' => now()]);
        PayrollService::refreshPaidStatus($p->id, $request->user()->id);
        if ($was) {
            PayrollService::emailPaid([$id]);
        }

        return response()->json(['status' => 'success']);
    }

    /** Slip gaji milik sendiri: hanya dari payroll yang sudah disetujui. */
    public function mine(Request $request): JsonResponse
    {
        $empId = optional($request->user()->employee)->id;
        $rows = DB::table('payroll_items as i')->join('payrolls as p', 'p.id', '=', 'i.payroll_id')
            ->join('employees as e', 'e.id', '=', 'i.employee_id')
            ->leftJoin('positions as ps', 'ps.id', '=', 'e.position_id')
            ->leftJoin('divisions as dv', 'dv.id', '=', 'e.division_id')
            ->where('i.employee_id', $empId)->whereIn('p.status', ['approved', 'paid'])
            ->orderByDesc('p.period')
            ->get(['i.*', 'p.period', 'p.pay_date', 'p.status as payroll_status', 'e.name', 'ps.name as position', 'dv.name as division']);

        return response()->json(['data' => $rows->map(fn ($r) => array_merge($this->slip($r), [
            'period' => $r->period, 'payDate' => $r->pay_date, 'payrollStatus' => $r->payroll_status,
        ]))]);
    }
}
