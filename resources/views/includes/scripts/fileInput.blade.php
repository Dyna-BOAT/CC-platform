<script>
document.getElementById('file').addEventListener('change', function(e) {
    const fileName = e.target.files[0]?.name;
    const fileNameSpan = document.getElementById('fileName');
    
    if (fileName) {
        fileNameSpan.textContent = fileName;
        fileNameSpan.classList.remove('text-muted');
        fileNameSpan.classList.add('text-success', 'fw-bold');
    } else {
        fileNameSpan.textContent = 'Nije izabrano';
        fileNameSpan.classList.remove('text-success', 'fw-bold');
        fileNameSpan.classList.add('text-muted');
    }
});
</script>