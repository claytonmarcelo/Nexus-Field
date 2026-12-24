{{--
    Marca da plataforma: o medalhão da logo oficial, no mesmo arquivo em toda a
    interface. `arquivo`/`lado` escolhem a resolução nativa; `animacao` liga o
    movimento de auto nível das telas abertas.
--}}
@props([
    'arquivo' => 'marca-nexus-64',
    'lado' => 64,
    'animacao' => null,
])

<img
    class="nf-brand-mark{{ $animacao ? ' nf-brand-mark--'.$animacao : '' }}"
    src="{{ \App\Support\SiteContent::get('logo_url') ?: asset('img/'.$arquivo.'.png') }}"
    width="{{ $lado }}"
    height="{{ $lado }}"
    style="width: {{ $lado / 16 }}rem; height: {{ $lado / 16 }}rem; max-width: 100%; max-height: 100%; object-fit: contain"
    decoding="async"
    alt=""
/>
