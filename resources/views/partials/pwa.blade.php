{{-- Registro do service worker (cache apenas de arquivos estáticos + página offline). --}}
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('{{ asset('sw.js') }}', { scope: '/' }).catch(function () {
                // Sem service worker o aplicativo continua funcionando normalmente.
            });
        });
    }
</script>
