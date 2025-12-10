<script>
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
            hiddenInput.name = "selected_users[]";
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