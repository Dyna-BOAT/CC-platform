<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.google-file-link').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            const fileName = this.dataset.fileName;
            const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

            const formData = new FormData();
            formData.append('fileName', fileName);

            fetch("/file-link", {
                method: 'POST',
                body: formData,
                headers: { 'X-CSRF-TOKEN': csrfToken }
            })
            .then(res => res.json())
            .then(data => {
                if(data.success) window.open(data.link, '_blank');
                else alert(data.message || 'Fajl nije pronađen.');
            })
            .catch(err => console.error(err));
        });
    });
});
</script>
