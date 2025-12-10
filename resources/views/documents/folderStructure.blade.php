@extends('layouts.app')

@include('layouts.navigation')
@section('content')
<div class="container">
    <table class="table table-bordered">
        <thead>
            <tr>
                <th>Folder ID</th>
                <th>Folder Name</th>
            </tr>
        </thead>
        <tbody>
            @include('documents.folderItem.tree-rows', ['nodes' => $tree, 'level' => 0])
        </tbody>
    </table>
</div>

@endsection