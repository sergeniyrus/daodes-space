<?php
namespace App\Http\Controllers\Api\Employee\V1;
use App\Http\Controllers\Controller;
use App\Models\OrganizationEmployee;
use App\Models\OrganizationEmployeeMembership;
use App\Support\EmployeePhone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class OrganizationWorkspaceController extends Controller
{
    public function invite(Request $request, int $organization)
    {
        $data = $request->validate([
            'name'=>['required','string','max:100'],
            'phone'=>['required','string','max:32'],
            'role'=>['required','in:cook,courier'],
        ]);
        try { $phone = EmployeePhone::normalize($data['phone']); }
        catch (InvalidArgumentException $e) { throw ValidationException::withMessages(['phone'=>$e->getMessage()]); }

        $employee = OrganizationEmployee::where('phone',$phone)->first();
        if (!$employee) {
            $employee = OrganizationEmployee::create([
                'name'=>trim($data['name']),
                'phone'=>$phone,
                'password'=>Str::random(64),
                'phone_verified_at'=>null,
            ]);
        }
        $status = $employee->phone_verified_at ? 'active' : 'pending';
        $membership = OrganizationEmployeeMembership::where('organization_id',$organization)->where('employee_id',$employee->id)->first();
        if ($membership && $membership->status === 'active') throw ValidationException::withMessages(['phone'=>'Сотрудник уже активен в организации.']);
        if ($membership) $membership->update(['role'=>$data['role'],'status'=>$status]);
        else $membership = OrganizationEmployeeMembership::create(['organization_id'=>$organization,'employee_id'=>$employee->id,'role'=>$data['role'],'status'=>$status]);

        return response()->json([
            'message'=>$status === 'active' ? 'Сотрудник добавлен в команду.' : 'Приглашение создано. Сотрудник должен запросить SMS-код и подтвердить телефон.',
            'data'=>['id'=>$membership->id,'name'=>$employee->name,'role'=>$membership->role,'status'=>$membership->status,'organization_id'=>$organization],
        ],201);
    }

    public function updateMembership(Request $request, int $organization, int $membership)
    {
        $data = $request->validate(['role'=>['sometimes','required','in:cook,courier'],'status'=>['sometimes','required','in:active,blocked']]);
        if (!$data) throw ValidationException::withMessages(['membership'=>'Не указаны изменения.']);
        $member = OrganizationEmployeeMembership::where('organization_id',$organization)->whereKey($membership)->with('employee')->firstOrFail();
        if ($member->role === 'admin') throw ValidationException::withMessages(['membership'=>'Нельзя изменить главную учётную запись управляющего.']);
        if (($data['status'] ?? null) === 'active' && !$member->employee?->phone_verified_at) throw ValidationException::withMessages(['status'=>'Нельзя активировать сотрудника без подтверждённого телефона.']);
        $member->update($data);
        return response()->json(['message'=>'Доступ сотрудника обновлён.']);
    }

    public function chatIndex(Request $request, int $organization)
    {
        abort_unless($request->user()->phone_verified_at,403,'Для чата необходимо подтвердить номер телефона.');
        $rows = DB::table('organization_employee_messages as m')->join('organization_employees as e','e.id','=','m.employee_id')
            ->where('m.organization_id',$organization)->orderByDesc('m.id')->limit(100)
            ->get(['m.id','m.employee_id','e.name as employee_name','m.body','m.created_at'])->reverse()->values();
        return response()->json(['data'=>$rows])->header('Cache-Control','private, no-store, max-age=0');
    }

    public function chatStore(Request $request, int $organization)
    {
        abort_unless($request->user()->phone_verified_at,403,'Для чата необходимо подтвердить номер телефона.');
        $data = $request->validate(['body'=>['required','string','max:2000']]);
        $id = DB::table('organization_employee_messages')->insertGetId([
            'organization_id'=>$organization,'employee_id'=>$request->user()->id,'body'=>trim($data['body']),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $row = DB::table('organization_employee_messages as m')->join('organization_employees as e','e.id','=','m.employee_id')
            ->where('m.id',$id)->first(['m.id','m.employee_id','e.name as employee_name','m.body','m.created_at']);
        return response()->json(['message'=>'Сообщение отправлено.','data'=>$row],201);
    }
}
