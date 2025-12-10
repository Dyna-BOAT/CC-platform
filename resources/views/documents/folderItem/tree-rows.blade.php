<div class="container">
    @foreach($nodes as $node)
    <tr>
        <td>{{ $node['id'] ?? '' }}</td>
        <td style="padding-left: {{ $level * 20 }}px">
            {{ $node['name'] ?? '' }}
        </td>
    </tr>

    @if(!empty($node['children']))
    @include('documents.folderItem.tree-rows', ['nodes' => $node['children'], 'level' => $level + 1])
    @endif

    @endforeach