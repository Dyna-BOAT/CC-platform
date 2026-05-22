@include('layouts.navigation')
<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dozvole pristupa folderama') }}
        </h2>
        <p class="text-sm text-gray-600 mt-1">
            Globalne dozvole — primenjuju se na sve projekte. Putanja mora biti ista kao na disku
            (npr. <code class="text-xs">1.0 Administracija/1.04 Ugovori/Investitor</code>).
            Dodela na roditeljskom folderu (panel/baza) važi i za sve podfoldere.
            Žute oznake su iz <code class="text-xs">config/access-rules.php</code> (menja se u kodu).
        </p>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
            @if(session('success'))
                <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded relative mb-4" role="alert">
                    <span class="block sm:inline">{{ session('success') }}</span>
                </div>
            @endif
            @if(session('error'))
                <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded relative mb-4" role="alert">
                    <span class="block sm:inline">{{ session('error') }}</span>
                </div>
            @endif

            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6 text-gray-900">
                    <div class="mb-4 flex flex-wrap justify-between items-center gap-3">
                        <h3 class="text-lg font-bold mb-0">
                            <i class="bi bi-folder-fill"></i> Struktura foldera ({{ count($folderPaths) }})
                        </h3>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="text-sm text-gray-600">
                                <i class="bi bi-info-circle"></i> Jedna struktura za sve projekte
                            </span>
                            @if(\App\Support\UserRoleAccess::canManageFolderPermissions(auth()->user()))
                                <form action="{{ route('panel.folders.refresh-cache') }}" method="POST" class="d-inline">
                                    @csrf
                                    <button type="submit" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-arrow-clockwise"></i> Osveži keš foldera
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="accessOverviewNotes" class="form-label fw-semibold mb-2">
                            <i class="bi bi-journal-text"></i> Napomena — pregled svih foldera i uloga
                        </label>
                        <textarea id="accessOverviewNotes"
                                  class="form-control font-monospace text-sm bg-light"
                                  rows="14"
                                  readonly
                                  onclick="this.select();">{{ $accessOverviewNotes }}</textarea>
                        <p class="text-muted small mt-1 mb-0">
                            Samo za čitanje. Klik u polje pa Ctrl+C za kopiranje. Ažurira se pri učitavanju stranice.
                        </p>
                    </div>

                    <div class="mb-4 p-3 rounded border border-gray-200 bg-gray-50 text-sm">
                        <div class="fw-semibold mb-2">Legenda</div>
                        <div class="d-flex flex-wrap gap-3 align-items-center">
                            <span><span class="badge bg-success">Uloga</span> dodeljena na panelu (baza)</span>
                            <span><span class="badge bg-primary">Grupa</span> dodeljena na panelu (baza)</span>
                            <span><span class="badge bg-warning text-dark"><i class="bi bi-file-code"></i> Config</span> iz access-rules.php (samo pregled)</span>
                        </div>
                        <p class="text-muted small mb-0 mt-2">
                            Uvek vide sve foldere: {{ implode(', ', \App\Support\FolderConfigAccessResolver::FULL_ACCESS_ROLES) }}.
                        </p>
                    </div>

                    @if(count($folderPaths) > 0)
                        <div class="space-y-3">
                            @foreach($folderPaths as $path)
                                @php
                                    $level = substr_count($path, '/');
                                    $paddingLeft = $level * 20;
                                    $assignedRoles = $folderRoles->get($path, collect());
                                    $configRules = $configRulesByPath[$path] ?? [];
                                @endphp
                                
                                <div class="border border-gray-200 rounded-lg p-4 hover:border-blue-300 transition"
                                     style="margin-left: {{ $paddingLeft }}px;">
                                    <div class="flex items-center justify-between">
                                        <div class="flex-1">
                                            <h4 class="font-semibold text-gray-800">
                                                <i class="bi bi-folder{{ $level > 0 ? '2' : '' }}"></i>
                                                {{ basename($path) }}
                                            </h4>
                                            <p class="text-xs text-gray-500 mt-1">{{ $path }}</p>
                                            
                                            @if($assignedRoles->count() > 0 || count($configRules) > 0)
                                                <div class="mt-2 space-y-2">
                                                    @if($assignedRoles->count() > 0)
                                                        <div>
                                                            <span class="text-xs text-gray-500 d-block mb-1">Panel / baza</span>
                                                            <div class="flex flex-wrap gap-2">
                                                                @foreach($assignedRoles as $folderRole)
                                                                    @if($folderRole->role_group)
                                                                        <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-blue-100 text-blue-800">
                                                                            <i class="bi bi-people-fill me-1"></i> {{ $folderRole->role_group }}
                                                                            <form action="{{ route('folders.removeRoleGlobal') }}"
                                                                                  method="POST"
                                                                                  class="inline ml-1"
                                                                                  onsubmit="return confirm('Ukloniti grupu rola?');">
                                                                                @csrf
                                                                                @method('DELETE')
                                                                                <input type="hidden" name="path" value="{{ $path }}">
                                                                                <input type="hidden" name="role_group" value="{{ $folderRole->role_group }}">
                                                                                <button type="submit" class="text-blue-600 hover:text-blue-900">
                                                                                    <i class="bi bi-x"></i>
                                                                                </button>
                                                                            </form>
                                                                        </span>
                                                                    @elseif($folderRole->role)
                                                                        <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-green-100 text-green-800">
                                                                            {{ $folderRole->role->name }}
                                                                            <form action="{{ route('folders.removeRoleGlobal') }}"
                                                                                  method="POST"
                                                                                  class="inline ml-1"
                                                                                  onsubmit="return confirm('Ukloniti ulogu?');">
                                                                                @csrf
                                                                                @method('DELETE')
                                                                                <input type="hidden" name="path" value="{{ $path }}">
                                                                                <input type="hidden" name="role_id" value="{{ $folderRole->role_id }}">
                                                                                <button type="submit" class="text-green-600 hover:text-green-900">
                                                                                    <i class="bi bi-x"></i>
                                                                                </button>
                                                                            </form>
                                                                        </span>
                                                                    @endif
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endif
                                                    @if(count($configRules) > 0)
                                                        <div>
                                                            <span class="text-xs text-gray-500 d-block mb-1">Config (access-rules.php)</span>
                                                            <div class="flex flex-wrap gap-2">
                                                                @foreach($configRules as $cfg)
                                                                    <span class="inline-flex items-center px-2 py-1 rounded text-xs font-medium bg-amber-100 text-amber-900 border border-amber-200"
                                                                          title="Grupa: {{ $cfg['group'] }}@if($cfg['matched_via'] !== $path) — uparivanje: {{ $cfg['matched_via'] }}@endif">
                                                                        <i class="bi bi-file-code me-1"></i>
                                                                        <strong>{{ $cfg['group'] }}</strong>:
                                                                        {{ implode(', ', $cfg['roles']) }}
                                                                    </span>
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                        
                                        <div>
                                            <button type="button" 
                                                    class="btn btn-sm btn-outline-primary"
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#assignRoleModal{{ md5($path) }}">
                                                <i class="bi bi-plus-circle"></i> Dodeli rolu
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Modal for assigning role -->
                                <div class="modal fade" id="assignRoleModal{{ md5($path) }}" tabindex="-1">
                                    <div class="modal-dialog">
                                        <div class="modal-content">
                                            <div class="modal-header">
                                                <h5 class="modal-title">Dodeli rolu</h5>
                                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                            </div>
                                            <form action="{{ route('folders.assignRoleGlobal') }}" method="POST">
                                                @csrf
                                                <div class="modal-body">
                                                    <input type="hidden" name="path" value="{{ $path }}">
                                                    
                                                    <div class="mb-3">
                                                        <label class="form-label font-semibold">Folder:</label>
                                                        <p class="text-sm text-gray-600">{{ $path }}</p>
                                                    </div>
                                                    
                                                    <div class="mb-3">
                                                        <label class="form-label font-semibold">Tip dodjele:</label>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="assign_type" id="assign_group_{{ md5($path) }}" value="group" checked onchange="toggleAssignType(this, '{{ md5($path) }}')">
                                                            <label class="form-check-label" for="assign_group_{{ md5($path) }}">
                                                                <i class="bi bi-people-fill"></i> Grupa rola
                                                            </label>
                                                        </div>
                                                        <div class="form-check">
                                                            <input class="form-check-input" type="radio" name="assign_type" id="assign_single_{{ md5($path) }}" value="single" onchange="toggleAssignType(this, '{{ md5($path) }}')">
                                                            <label class="form-check-label" for="assign_single_{{ md5($path) }}">
                                                                <i class="bi bi-person-fill"></i> Pojedinačna uloga
                                                            </label>
                                                        </div>
                                                    </div>

                                                    <div class="mb-3" id="role_group_select_{{ md5($path) }}">
                                                        <label for="role_group_{{ md5($path) }}" class="form-label">Izaberi grupu rola</label>
                                                        <select name="role_group" id="role_group_{{ md5($path) }}" class="form-select">
                                                            <option value="">-- Izaberi grupu --</option>
                                                            @php
                                                                $roleGroups = config('access-rules.access_rules', []);
                                                            @endphp
                                                            @foreach($roleGroups as $groupName => $groupData)
                                                                <option value="{{ $groupName }}">{{ $groupName }} ({{ implode(', ', $groupData['roles']) }})</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    
                                                    <div class="mb-3" id="role_select_{{ md5($path) }}" style="display: none;">
                                                        <label for="role_id_{{ md5($path) }}" class="form-label">Izaberi rolu</label>
                                                        <select name="role_id" id="role_id_{{ md5($path) }}" class="form-select">
                                                            <option value="">-- Izaberi --</option>
                                                            @foreach($roles as $role)
                                                                <option value="{{ $role->id }}">{{ $role->name }}</option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                        Otkaži
                                                    </button>
                                                    <button type="submit" class="btn btn-primary">
                                                        Dodeli
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-4">
                            <p class="text-yellow-800">
                                <i class="bi bi-info-circle"></i> Nema dostupnih foldera u strukturi
                            </p>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <script>
        function toggleAssignType(radio, pathHash) {
            const groupSelect = document.getElementById('role_group_select_' + pathHash);
            const singleSelect = document.getElementById('role_select_' + pathHash);
            const groupInput = document.getElementById('role_group_' + pathHash);
            const singleInput = document.getElementById('role_id_' + pathHash);
            
            if (radio.value === 'group') {
                groupSelect.style.display = 'block';
                singleSelect.style.display = 'none';
                groupInput.required = true;
                singleInput.required = false;
                singleInput.value = ''; // Clear role_id when using group
                singleInput.disabled = true; // Disable so it's not sent
            } else {
                groupSelect.style.display = 'none';
                singleSelect.style.display = 'block';
                groupInput.required = false;
                singleInput.required = true;
                groupInput.value = ''; // Clear role_group when using single role
                groupInput.disabled = true; // Disable so it's not sent
                singleInput.disabled = false;
            }
        }
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            // Set initial state for all modals
            const groupRadios = document.querySelectorAll('[id^="assign_group_"]');
            groupRadios.forEach(radio => {
                if (radio.checked) {
                    const pathHash = radio.id.replace('assign_group_', '');
                    const singleInput = document.getElementById('role_id_' + pathHash);
                    if (singleInput) {
                        singleInput.disabled = true;
                    }
                }
            });
        });
    </script>
</x-app-layout>
