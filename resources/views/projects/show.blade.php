@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h1 class="text-2xl font-bold mb-4">
    <button type="button" class="btn btn-sm btn-warning ms-2 col-md-3" style="float:left" data-bs-toggle="modal"
        data-bs-target="#alarmModalDokument">
        Dodaj dokument
    </button>
    @if(auth()->user()->hasAnyRole(['admin','superadmin','Koordinator projekta', 'Rukovodilac radova na gradilištu AG', 'Rukovodilac radova na gradilistu AG', 'Menadžer gradilišne dokumentacije', 'Menadzer gradilisne dokumentacije']))
    <a href="{{ route('plan.podugovaranja.index', $project->id) }}" class="btn btn-sm btn-info ms-2 col-md-3" style="float:left">
        Ažuriranje ugovaranja
    </a>
    <a href="{{ route('plan.podugovaranja.plan', $project->id) }}" class="btn btn-sm btn-primary ms-2 col-md-3" style="float:left">
        Ažuriranje plana podugovaranja
    </a>
    @endif

    @include('projects.partials.documentation-stats')

    <form action="{{ route('structure.create', $project) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
        @csrf

        <div>
            @error('file')
            <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
            @enderror
        </div>
        <form action="{{ route('structure.create', $project->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <button type="submit" class="btn btn-sm btn-outline-dark ms-2 col-md-3">
                Dodaj semu dokumentacije
            </button>
        </form>
    </form>
    </button>

    <!-- Modal -->
    <div class="modal fade" id="alarmModalDokument" tabindex="-1"
        aria-labelledby="alarmModalDokument" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                @if(session('success'))
                <div class="bg-green-200 text-green-800 p-2 rounded mb-4">
                    {{ session('success') }}
                </div>
                @endif

                @if(session('error'))
                <div class="bg-red-200 text-red-800 p-2 rounded mb-4">
                    {{ session('error') }}
                </div>
                @endif

                <form action="{{ route('google.upload', $project->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf

                    <div>
                        <label for="file" class="block text-sm font-medium text-gray-700">Odaberi fajl</label>
                        <input type="file" name="file[]" id="file"
                            class="mt-1 block w-full border-gray-300 rounded-md shadow-sm focus:border-indigo-500 focus:ring-indigo-500 sm:text-sm">
                        @error('file')
                        <p class="text-red-600 text-sm mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <button type="submit"
                            class="px-4 py-2 bg-indigo-600 text-black rounded-md hover:bg-indigo-700">
                            Upload na Google Drive
                        </button>
                    </div>
                </form>

            </div>
        </div>
    </div>
    @if(session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <table class="table table-bordered w-full">
        <thead class="bg-gray-200">
            <tr>
                <th>Dokumentacija</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @php
            $rootFolders = collect($rootFolders)->sortBy('name')->values()->all();
            @endphp
            @foreach($rootFolders as $folder)
            <div class="mb-1 com-md-12" style="overflow:hidden">
                <tr>
                    <td>
                        <div class="col-md-6" style="float:left">
                            📁 <a href="{{ route('projects.folder', ['project' => $project->id, 'path' => $folder['path'] ?? $folder['name']]) }}" class="text-blue-600 underline">
                                {{ basename($folder['name']) }}
                            </a>
                        </div>
                    </td>
                    <td>
                    </td>
                    <td>
                        <button type="button" class="btn btn-sm btn-outline-primary ms-2 col-md-6 mb-2" style="float:left" data-bs-toggle="modal"
                            data-bs-target="#svaObavestenjaModal{{ md5($folder['name']) }}">
                            Vidi sva obaveštenja
                        </button>
                        <button type="button" class="btn btn-sm btn-primary ms-2 col-md-6" style="float:left" data-bs-toggle="modal"
                            data-bs-target="#alarmModal{{ md5($folder['name']) }}">
                            Napravi obaveštenje
                        </button>
                    </td>
                    <td>
                    </td>
                </tr>
            </div>

            <!-- Modal -->
            <div class="modal fade" id="alarmModal{{ md5($folder['name']) }}" tabindex="-1"
                aria-labelledby="alarmModalLabel{{ md5($folder['name']) }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content">
                        <form method="POST" action="{{ route('alarms.store') }}">
                            @csrf
                            <div class="modal-header">
                                <h5 class="modal-title" id="alarmModalLabel{{ md5($folder['name']) }}">
                                    Novi alarm za folder "{{ basename($folder['name']) }}"
                                </h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                <!-- Hidden polja -->
                                <input type="hidden" name="project_id" value="{{ $project->id }}">
                                <input type="hidden" name="folder_id" value="{{ $folder['id'] }}">

                                <div class="mb-3">
                                    <label class="form-label">Tip alarma</label>
                                    <select name="type" class="form-select" required>
                                        <option value="system">Sistemski</option>
                                        <option value="user">Korisnički</option>
                                        <option value="critical">Kritični</option>
                                        <option value="info">Informacija</option>
                                    </select>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Poruka</label>
                                    <input type="text" name="message" class="form-control" required>
                                </div>

                                <div class="mb-3">
                                    @php $selectId = 'users_' . md5($folder['name']); @endphp
                                    <label class="form-label">Dodaj korisnike za slanje obaveštenja:</label>
                                    <input type="text" 
                                    id="userSearch" 
                                    class="form-control userSearch" 
                                    placeholder="Unesi ime ili email." 
                                    autocomplete="off" />
                                    <!-- <select name="searchResults" id="searchResults" class="form-select">

                                    </select>
                                    <small class="form-text text-muted">
                                        Povlači korisnike koji su uključeni na projekat ili
                                        pretraži po imenu/email-u.
                                    </small> -->
                                </div>

                                <div class="mb-3">
                                    <label class="form-label">Boja</label>
                                    <select name="color" class="form-select">
                                        <option value="red">🔴 Crvena</option>
                                        <option value="yellow">🟡 Žuta</option>
                                        <option value="green">🟢 Zelena</option>
                                    </select>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                <button type="submit" class="btn btn-primary">Sačuvaj</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            @endforeach
            </td>
            </tr>
        </tbody>
    </table>
</div>

@push('scripts')
<script>
    document.addEventListener("DOMContentLoaded", function () {
    document.querySelectorAll("input.userSearch").forEach(input => {
        const results = document.createElement("ul");
        results.className = "list-group position-absolute mt-1 w-100";
        input.parentNode.style.position = "relative";
        input.parentNode.appendChild(results);

        const selectedUsersContainer = document.createElement("div");
        selectedUsersContainer.className = "mt-2 d-flex flex-wrap gap-2";
        input.parentNode.appendChild(selectedUsersContainer);

        const hiddenInput = document.createElement("input");
        hiddenInput.type = "hidden";
        hiddenInput.name = "selected_users[]"; // Laravel-friendly
        input.parentNode.appendChild(hiddenInput);

        let timeout = null;
        let selectedUsers = [];

        input.addEventListener("input", function () {
            const query = input.value.trim();
            clearTimeout(timeout);
            results.innerHTML = "";

            if (query.length < 2) return;

            timeout = setTimeout(() => {
                fetch(`/users/search?q=${encodeURIComponent(query)}`)
                    .then(res => res.json())
                    .then(data => {
                        results.innerHTML = "";

                        if (!data.length) {
                            results.innerHTML = `<li class="list-group-item">Nema rezultata</li>`;
                            return;
                        }

                        data.forEach(user => {
                            const li = document.createElement("li");
                            li.className = "list-group-item list-group-item-action";
                            li.textContent = `${user.name} (${user.email})`;
                            li.dataset.id = user.id;

                            li.addEventListener("click", () => {
                                if (!selectedUsers.find(u => u.id === user.id)) {
                                    selectedUsers.push(user);

                                    const tag = document.createElement("span");
                                    tag.className = "badge bg-primary d-flex align-items-center gap-1";
                                    tag.style.padding = "0.5em 0.75em";
                                    tag.style.fontSize = "0.9em";

                                    const nameSpan = document.createElement("span");
                                    nameSpan.textContent = user.name;

                                    const removeBtn = document.createElement("button");
                                    removeBtn.type = "button";
                                    removeBtn.className = "btn-close btn-close-white btn-sm ms-1";
                                    removeBtn.style.fontSize = "0.6em";

                                    removeBtn.addEventListener("click", () => {
                                        selectedUsers = selectedUsers.filter(u => u.id !== user.id);
                                        tag.remove();
                                        updateHiddenInput();
                                    });

                                    tag.appendChild(nameSpan);
                                    tag.appendChild(removeBtn);
                                    selectedUsersContainer.appendChild(tag);

                                    updateHiddenInput();
                                }

                                input.value = "";
                                results.innerHTML = "";
                            });

                            results.appendChild(li);
                        });
                    })
                    .catch(err => console.error("Greška:", err));
            }, 300);
        });

        function updateHiddenInput() {
            hiddenInput.value = selectedUsers.map(u => u.id);
        }
    });
});
    // document.addEventListener("DOMContentLoaded", function() {
    //     console.log("TEST");

    //     document.querySelectorAll('input.userSearch').forEach(input => {
    //         const results = document.createElement('ul');
    //         results.className = 'list-group';
    //         input.parentNode.appendChild(results);

    //         let timeout = null;

    //         input.addEventListener("input", function() {
    //             const query = input.value.trim();
    //             console.log("Query:", query);
    //             clearTimeout(timeout);
    //             results.innerHTML = "";

    //             if (query.length < 2) return;

    //             timeout = setTimeout(() => {
    //                 console.log("Šaljem AJAX upit sa:", query);

    //                 fetch(`/users/search?q=${encodeURIComponent(query)}`)
    //                     .then(res => res.json())
    //                     .then(data => {
    //                         console.log("Odgovor sa servera:", data);

    //                         if (!data.length) {
    //                             results.innerHTML = `<li class="list-group-item">Nema rezultata</li>`;
    //                             return;
    //                         }

    //                         data.forEach(user => {
    //                             const li = document.createElement("li");
    //                             li.className = "list-group-item list-group-item-action";
    //                             li.textContent = `${user.name} (${user.email})`;
    //                             li.dataset.id = user.id;

    //                             li.addEventListener("click", () => {
    //                                 console.log(`Izabrao korisnika: ${user.name}`);
    //                                 input.value = user.email;
    //                                 results.innerHTML = "";
    //                             });

    //                             results.appendChild(li);
    //                         });
    //                     })
    //                     .catch(err => console.error("Greška:", err));
    //             }, 300);
    //         });
    //     });
    // });
</script>
@endpush
@endsection