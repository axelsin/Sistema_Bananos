{{-- Actualiza una parte de la página con el HTML que devuelve $url. Recibe $id, $url e $intervalo. --}}
@push('scripts')
    <script>
        (function () {
            const zona = document.getElementById(@json($id));
            let anterior = null;

            window.sondear({
                url: @json($url),
                intervalo: @json($intervalo),
                formato: 'html',
                alRecibir(html) {
                    // Si nada cambió, no se toca la página y no se pierde el foco.
                    if (html !== anterior) {
                        anterior = html;
                        zona.innerHTML = html;
                    }
                },
            });
        })();
    </script>
@endpush
