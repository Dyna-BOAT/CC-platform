<div class="table-responsive">
<table class="table table-bordered table-striped align-middle">
    <thead class="table-light">
        <tr>
            <th><small>Naziv projekta</small></th>
            <th><small>Status</small></th>
            <th><small>Akcije</small></th>
        </tr>
    </thead>
    <tbody>
        @forelse($projects as $project)
            @include('projects.partials.project-list-row', [
                'project' => $project,
                'rolesTopExec' => $rolesTopExec,
            ])
        @empty
            <tr>
                <td colspan="3" class="text-center text-muted">{{ $emptyMessage ?? 'Nema projekata.' }}</td>
            </tr>
        @endforelse
    </tbody>
</table>
</div>
