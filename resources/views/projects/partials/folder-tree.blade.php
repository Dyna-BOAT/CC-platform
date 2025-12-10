<li>
    <strong>{{ $node['path'] ?: 'Root' }}</strong>

    @if(!empty($node['files']))
    <ul>
        @foreach($node['files'] as $file)
        <li>
            📄 <a href="{{ route('projects.download', ['project' => $project->id, 'path' => $file]) }}"
                class="text-blue-600 underline">
                {{ basename($file) }}
            </a>
        </li>
        @endforeach
    </ul>
    @endif

    @if(!empty($node['folders']))
    <ul>
        @foreach($node['folders'] as $folder)
        @include('projects.partials.folder-tree', ['node' => $folder])
        @endforeach
    </ul>
    @endif
</li>