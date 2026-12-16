{{--
    Rodapé das telas abertas: só o medalhão da logo ao lado do texto literal
    `© 2026 NEXUS-FIELD`, sem repetir o nome da marca. O crédito fica no canto
    direito inferior do mesmo rodapé.
--}}
<footer class="nf-public-footer">
    <div class="container nf-public-footer-row">
        <div class="nf-public-footer-left">
            <span class="nf-brand nf-public-footer-brand" aria-hidden="true">
                <x-ui.brand-mark lado="22" />
            </span>
            @php($nfSite = \App\Support\SiteContent::current())
            <span class="nf-public-footer-copyright">{{ $nfSite['footer_copyright'] ?: '© 2026 NEXUS-FIELD' }}</span>
            @if ($nfSite['contact_email'])
                <a href="mailto:{{ $nfSite['contact_email'] }}">{{ $nfSite['contact_email'] }}</a>
            @endif
            @if ($nfSite['contact_phone'])
                <span>{{ $nfSite['contact_phone'] }}</span>
            @endif
            @if ($nfSite['footer_description'])<span>{{ $nfSite['footer_description'] }}</span>@endif
            @if ($nfSite['contact_address'])<span>{{ $nfSite['contact_address'] }}</span>@endif
            @if ($nfSite['contact_hours'])<span>{{ $nfSite['contact_hours'] }}</span>@endif
        </div>
        <span class="nf-public-footer-credit">{{ $nfSite['footer_credit'] ?: 'Desenvolvido por Clayton Marcelo' }}</span>
    </div>
</footer>
