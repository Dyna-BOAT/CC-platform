<script>
document.addEventListener("DOMContentLoaded", function() {
    document.querySelectorAll("input.komitentSearch").forEach(input => {
        // Kreiramo container za rezultate
        const results = document.createElement("ul");
        results.className = "list-group position-absolute mt-1 w-100";
        input.parentNode.style.position = "relative";
        input.parentNode.appendChild(results);

        // Sigurno tražimo textarea.nominovani
        const td = input.closest('td');
        const tr = input.closest('tr');
        const textArea = (td ? td.querySelector("textarea.nominovani") : null) ||
                         (tr ? tr.querySelector("textarea.nominovani") : null);

        // Ako nema textarea, ništa ne radimo
        if(!textArea) return;

        // Container za vizuelne tagove selektovanih korisnika
        const selectedUsersContainer = document.createElement("div");
        selectedUsersContainer.className = "mt-2 d-flex flex-wrap gap-2";
        input.parentNode.appendChild(selectedUsersContainer);

        let timeout = null;
        let selectedUsers = [];

        input.addEventListener("input", function() {
            const query = input.value.trim();
            clearTimeout(timeout);
            results.innerHTML = "";

            if(query.length < 2) return; // ne traži ako je premalo slova

            timeout = setTimeout(() => {
                fetch(`/partners/search?q=${encodeURIComponent(query)}`)
                .then(res => res.json())
                .then(data => {
                    results.innerHTML = "";
                    if(!data.length) { 
                        results.innerHTML = `<li class="list-group-item">Nema rezultata</li>`; 
                        return; 
                    }

                    data.forEach(user => {
                        const li = document.createElement("li");
                        li.className = "list-group-item list-group-item-action";
                        li.textContent = user.naziv + (user.pib ? ` (${window.partnerPoreznaOznaka(user)}: ${user.pib})` : '');
                        li.dataset.id = user.id;

                        li.addEventListener("click", () => {
                            // Dodajemo korisnika samo ako nije već selektovan
                            if(!selectedUsers.find(u => u.id === user.id)) {
                                selectedUsers.push(user);

                                // Ažuriramo textarea
                                let current = textArea.value.trim();
                                if(current && !current.endsWith(',')) current += ', ';
                                textArea.value = current + user.naziv;

                                // Kreiramo vizuelni tag
                                const tag = document.createElement("span");
                                tag.className = "badge bg-primary d-flex align-items-center gap-1";
                                tag.style.padding = "0.5em 0.75em";
                                tag.style.fontSize = "0.9em";

                                const nameSpan = document.createElement("span");
                                nameSpan.textContent = user.naziv;

                                const removeBtn = document.createElement("button");
                                removeBtn.type = "button";
                                removeBtn.className = "btn-close btn-close-white btn-sm ms-1";
                                removeBtn.style.fontSize = "0.6em";

                                removeBtn.addEventListener("click", () => {
                                    selectedUsers = selectedUsers.filter(u => u.id !== user.id);
                                    tag.remove();
                                    textArea.value = selectedUsers.map(u => u.naziv).join(', ');
                                });

                                tag.appendChild(nameSpan);
                                tag.appendChild(removeBtn);
                                selectedUsersContainer.appendChild(tag);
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

        // Zatvori dropdown ako klikneš van inputa
        document.addEventListener("click", function(e) {
            if (!e.target.closest('.komitentSearch')) {
                results.innerHTML = "";
            }
        });
    });
});
</script>