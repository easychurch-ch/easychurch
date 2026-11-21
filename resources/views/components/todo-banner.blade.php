{{-- Hinweis «hier ist etwas zu tun» (Ampel orange/rot) oben auf einer Seite. Verwendung: <x-todo-banner route="admin.users" hint="…" /> --}}
@props(['route', 'hint' => null])
@php $todo = \App\Support\Todos::forRoute(auth()->user(), $route); @endphp
@if ($todo)
    <div class="todo-banner todo-{{ $todo['level'] }}" role="status">
        <span class="badge badge-{{ $todo['level'] }}">{{ $todo['count'] }}</span>
        <span><b>{{ $todo['label'] }}.</b> @if ($hint){{ $hint }}@endif</span>
    </div>
@endif
