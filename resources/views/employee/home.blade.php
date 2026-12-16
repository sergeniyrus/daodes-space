@extends('template')

@section('title_page')
    Рабочий кабинет сотрудника
@endsection

@section('main')
<div style="width:min(760px,calc(100% - 28px));margin:30px auto;padding:24px;box-sizing:border-box;color:#fff;background:#171a2b;border:1px solid rgba(255,215,0,.45);border-radius:16px">
    <h1 style="color:gold;margin-top:0">Рабочий кабинет</h1>
    <p>Здравствуйте, {{ $employee->name }}.</p>
    <h2 style="font-size:1.1rem">Ваши организации</h2>
    @forelse($memberships as $membership)
        <div style="padding:14px;margin:10px 0;background:rgba(255,255,255,.05);border-radius:10px">
            <strong>{{ $membership->organization?->name }}</strong>
            <span style="color:#bbb"> — {{ $membership->role }}</span>
        </div>
    @empty
        <p>Нет активных организаций. Обратитесь к менеджеру.</p>
    @endforelse
    <form method="POST" action="{{ route('employee.logout') }}">
        @csrf
        <button type="submit" style="margin-top:18px;padding:10px 18px;border:1px solid gold;border-radius:9px;background:transparent;color:gold;cursor:pointer">Выйти</button>
    </form>
</div>
@endsection
