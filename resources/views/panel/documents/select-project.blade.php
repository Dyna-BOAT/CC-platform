@include('layouts.navigation')
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('dashboard.folder_permissions') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <h3 class="text-lg font-bold mb-6">
                        <i class="bi bi-shield-lock"></i> Izaberite projekat
                    </h3>

                    @if($projects->count() > 0)
                        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                            @foreach($projects as $project)
                                <a href="{{ route('roles.folders.root', $project->id) }}" 
                                   class="block p-4 border border-gray-200 rounded-lg hover:border-blue-500 hover:bg-blue-50 transition">
                                    <div class="flex items-center justify-between">
                                        <div>
                                            <h4 class="font-semibold text-gray-900">
                                                {{ $project->projekat_naziv }}
                                            </h4>
                                            @if($project->projekat_opis)
                                                <p class="text-sm text-gray-600 mt-1">
                                                    {{ Str::limit($project->projekat_opis, 100) }}
                                                </p>
                                            @endif
                                            <p class="text-xs text-gray-500 mt-2">
                                                <i class="bi bi-folder"></i> 
                                                {{ $project->folders->count() }} foldera
                                            </p>
                                        </div>
                                        <div class="text-blue-500 text-xl">
                                            <i class="bi bi-chevron-right"></i>
                                        </div>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    @else
                        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                            <p class="text-yellow-800">
                                <i class="bi bi-info-circle"></i> Nema dostupnih projekata
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
