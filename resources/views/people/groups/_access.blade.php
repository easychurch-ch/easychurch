{{-- Seitenleiste der Gruppe: worauf ihre Mitglieder im Schliesssystem berechtigt sind --}}
@php
    use App\Modules\Access\AccessGroups;
    $edit = Gate::allows('reservations.resources');
    $grants = AccessGroups::grants(['group_id' => $g->id]);
    $free = $edit ? DB::table('access_groups')->whereNotIn('id', $grants->pluck('access_group_id'))->orderBy('name')->get(['id', 'name']) : collect();
@endphp
<div class="card pad" id="access">
    <h3 style="margin-top:0">Schliesssystem</h3>
    @forelse ($grants as $a)
        <div style="display:flex;align-items:center;gap:8px"><span style="flex:1;min-width:0;overflow-wrap:anywhere"><a href="{{ route('admin.access-groups.show', $a->access_group_id) }}">{{ $a->access_name }}</a>@if ($a->include_subgroups) <small class="muted">mit Untergruppen</small>@endif</span>
            @if ($edit)<form method="post" action="{{ route('admin.access-groups.revoke', $a->id) }}">@csrf @method('delete')<button class="btn-link" style="color:var(--danger);padding:6px" title="Berechtigung entfernen" aria-label="Berechtigung auf «{{ $a->access_name }}» entfernen" data-confirm="«{{ $g->name }}» die Berechtigung auf «{{ $a->access_name }}» entziehen?">{!! \App\Support\Icon::svg('trash', 16) !!}</button></form>@endif
        </div>
    @empty<span class="muted">Auf keine Schliessgruppe berechtigt.</span>@endforelse
    @if ($free->isNotEmpty())
        <form method="post" action="{{ route('admin.access-groups.grant') }}" class="stack" style="gap:10px;margin-top:12px">
            @csrf<input type="hidden" name="group_id" value="{{ $g->id }}">
            <label class="field">Schliessgruppe<select name="access_group_id" required><option value="">Bitte wählen …</option>@foreach ($free as $f)<option value="{{ $f->id }}">{{ $f->name }}</option>@endforeach</select></label>
            @if ($children->isNotEmpty())<label class="chk"><input type="checkbox" name="include_subgroups" value="1"> <span>auch Mitglieder der Untergruppen</span></label>@endif
            <div><button class="btn" type="submit">Berechtigen</button></div>
        </form>
    @endif
</div>
