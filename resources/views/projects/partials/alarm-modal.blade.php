<div class="modal fade" id="alarmModal{{ md5($folder['name']) }}" tabindex="-1"
    aria-labelledby="alarmModalLabel{{ md5($folder['name']) }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="{{ route('alarms.store') }}" enctype="multipart/form-data">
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
                    <input type="hidden" name="folder_id" value="{{ Auth::user()->id }}">

                    <!-- Tip alarma -->
                    <div class="mb-3">
                        <label class="form-label">Tip alarma</label>
                        <select name="type" class="form-select" required>
                            <option value="system">Sistemski</option>
                            <option value="user">Korisnički</option>
                            <option value="critical">Kritični</option>
                            <option value="info">Informacija</option>
                        </select>
                    </div>

                    <!-- Poruka -->
                    <div class="mb-3">
                        <label class="form-label">Poruka</label>
                        <input type="text" name="message" class="form-control" required>
                    </div>

                    <!-- File -->
                    <div class="mb-3">
                        <label class="form-label">Naziv dokumenta (opciono)</label>
                        <input type="text" name="file_name" class="form-control" placeholder="Unesi naziv dokumenta">
                        <small class="form-text text-muted">Unesi naziv fajla koji se očekuje u ovom folderu.</small>
                    </div>

                    <!-- Expected date -->
                    <div class="mb-3">
                        <label class="form-label">Očekivani datum</label>
                        <input type="date" name="expected_date" class="form-control">
                        <small class="form-text text-muted">Do kada se očekuje da fajl bude dodat.</small>
                    </div>

                    <!-- Korisnici -->
                    <div class="mb-3">
                        @php $selectId = 'users_' . md5($folder['name']); @endphp
                        <label class="form-label">Dodaj korisnike za slanje obaveštenja:</label>
                        <input type="text"
                            id="userSearch"
                            class="form-control userSearch"
                            placeholder="Unesi ime ili email."
                            autocomplete="off" />
                    </div>

                    <!-- Boja -->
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

<!-- Breadcrumb -->
@push('scripts')
<script>
    fileInput.addEventListener('change', () => {
        const file = fileInput.files[0];
        if (file) {
            fileNameSpan.textContent = file.name;
        } else {
            fileNameSpan.textContent = 'Nije izabrano';
        }
    });
    document.addEventListener('click', e => {
        if (e.target.classList.contains('folder-item')) {
            const path = e.target.dataset.path;
            fetch(`/projects/{{ $project->id }}/folder/${encodeURIComponent(path)}`, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest'
                    }
                })
                .then(r => r.json())
                .then(data => {
                    // Ukloni stare dokumente, prikaži nove
                    document.querySelector('#documents-container').innerHTML =
                        data.documents.map(d => `<a href="${d.link}" target="_blank">${d.name}</a><br>`).join('');
                });
        }
    });

    document.addEventListener("DOMContentLoaded", function() {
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

            input.addEventListener("input", function() {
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
</script>
@endpush