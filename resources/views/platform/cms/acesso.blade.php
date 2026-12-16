@php
    $v = fn ($c) => old($c, $site[$c] ?? '');
    $seg = function ($campo, $opcoesCampo) use ($v) {
        $html = '<div class="nf-seg" role="radiogroup">';
        foreach ($opcoesCampo as $valor => $texto) {
            $html .= '<label><input type="radio" name="'.$campo.'" value="'.e($valor).'"'.($v($campo) === $valor ? ' checked' : '').'>'.e($texto).'</label>';
        }
        return $html.'</div>';
    };
    $slider = function ($campo, $rotulo, $min, $max, $unidade) use ($v) {
        return '<label class="form-label" for="cms-'.$campo.'">'.e($rotulo).'</label><div class="nf-slider mb-3"><input type="range" name="'.$campo.'" id="cms-'.$campo.'" min="'.$min.'" max="'.$max.'" value="'.e($v($campo)).'" data-nf-out="out-'.$campo.'"><output id="out-'.$campo.'">'.e($v($campo)).' '.e($unidade).'</output></div>';
    };
@endphp
<div class="nf-cms-grid">
<div class="nf-cms-stack">
    <section class="nf-cms-card">
        <h3>Identidade Visual &amp; Uploads (Arrasta e Solta)</h3>
        <p class="nf-cms-hint">Cada campo exibe a dimensão ideal e a prévia integral da imagem enviada sem cortes.</p>
        <div class="nf-uploads">
        @foreach ([['upload_cover','CAPA LATERAL DAS TELAS DE ACESSO (LOGIN, CADASTRO E RECUPERAR SENHA)','1200 × 1600 px (3:4 vertical)','PNG, JPG ou WebP · Máx. 512 KB','Se ficar vazio, é utilizado o painel institucional padrão do Nexus Field em verde e preto.',$site['auth_cover_image']],
                   ['upload_logo','LOGOTIPO PERSONALIZADO DA PLATAFORMA','512 × 512 px (1:1 quadrada)','PNG, JPG, WebP ou SVG · Máx. 512 KB','Opcional. Quando não enviada, permanece o emblema oficial do Nexus Field.',$site['logo_url']],
                   ['upload_emblem','EMBLEMA CENTRAL EXCLUSIVO','512 × 512 px (1:1 quadrada)','PNG, JPG, WebP ou SVG · Máx. 512 KB','Usado quando a origem do logo central é “Imagem exclusiva”.',$site['emblem_image']]] as [$nome,$titulo,$dim,$fmt,$nota,$atual])
            <div class="nf-upload"><p class="fw-bold small mb-0">{{ $titulo }}</p><span class="nf-dim">{{ $dim }}</span>
            <label class="nf-drop d-block" data-nf-drop>
                <input class="visually-hidden" type="file" name="{{ $nome }}" accept="image/png,image/jpeg,image/webp,image/svg+xml" data-nf-drop-input>
                @if ($atual)<img src="{{ $atual }}" alt="Prévia atual" data-nf-drop-img>@else<i class="fa-solid fa-arrow-up-from-bracket d-block mb-2"></i>@endif
                <strong class="d-block">Arraste e solte a imagem aqui ou clique para enviar</strong>
                <span class="nf-cms-hint">Dimensão recomendada: <strong>{{ $dim }}</strong><br>{{ $fmt }}</span>
            </label>
            <p class="nf-cms-hint mt-2 mb-0">{{ $nota }}</p></div>
        @endforeach
        </div>
        <div class="row g-3">
            <div class="col-md-4"><x-ui.input label="Nome da marca" name="brand_name" :value="$v('brand_name')" /></div>
            <div class="col-md-4"><x-ui.input label="Slogan" name="brand_tagline" :value="$v('brand_tagline')" /></div>
            <div class="col-md-4"><label class="form-label">Cor primária</label><input class="form-control form-control-color w-100" type="color" name="primary_color" value="{{ $v('primary_color') }}"></div>
        </div>
        <input type="hidden" name="logo_url" value="{{ $site['logo_url'] }}">
        <input type="hidden" name="auth_cover_image" value="{{ $site['auth_cover_image'] }}">
        <input type="hidden" name="emblem_image" value="{{ $site['emblem_image'] }}">
    </section>

    <section class="nf-cms-card">
        <h3>Ajuste Preciso de Posição e Tamanho da Logo</h3>
        <p class="nf-cms-hint">Configure tamanho em pixels, posicionamento e deslocamento X/Y com reflexo no preview e nas telas reais.</p>
        <button type="button" class="btn btn-link p-0 mb-2" data-nf-reset="brand">Resetar logo</button>
        <p class="form-label">Posição nas telas de acesso (Login / Cadastro / Recuperação)</p>{!! $seg('brand_auth_position', $opcoes['brand_auth_position']) !!}
        <p class="form-label mt-3">Alinhamento horizontal</p>{!! $seg('brand_align', $opcoes['brand_align']) !!}
        <div class="mt-3">{!! $slider('brand_logo_size','Tamanho da logo',20,96,'px') !!}</div>
        <div class="row"><div class="col-md-6">{!! $slider('brand_offset_x','Posição Horizontal (X)',-200,200,'px') !!}</div>
        <div class="col-md-6">{!! $slider('brand_offset_y','Posição Vertical (Y)',-200,200,'px') !!}</div></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="brand_frame" value="destaque" id="cms-brand_frame" @checked($v('brand_frame') === 'destaque')>
        <label class="form-check-label" for="cms-brand_frame">Exibir moldura verde ao redor do emblema da logo</label></div>
        {{-- sem moldura quando desmarcado --}}
        <script>document.currentScript.closest('form').addEventListener('submit',function(){var c=document.getElementById('cms-brand_frame');if(c&&!c.checked){var h=document.createElement('input');h.type='hidden';h.name='brand_frame';h.value='nenhuma';this.appendChild(h);}});</script>
    </section>

    <section class="nf-cms-card">
        <h3>Logo Central da Capa (Emblema das Telas de Acesso)</h3>
        <p class="nf-cms-hint">Manipule centralização, tamanho, opacidade, deslocamento, rotação e imagem exclusiva da marca central.</p>
        <button type="button" class="btn btn-link p-0 mb-2" data-nf-reset="emblem">Centralizar / Resetar</button>
        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="emblem_visible" value="1" id="cms-emblem_visible" @checked($v('emblem_visible') === '1')>
        <label class="form-check-label" for="cms-emblem_visible">Exibir logo central no painel lateral das telas de acesso</label></div>
        <p class="form-label">Origem do logo central</p>{!! $seg('emblem_source', $opcoes['emblem_source']) !!}
        <p class="form-label mt-3">Alinhamento horizontal</p>{!! $seg('emblem_align', $opcoes['emblem_align']) !!}
        <p class="form-label mt-3">Alinhamento vertical</p>{!! $seg('emblem_align_v', $opcoes['emblem_align_v']) !!}
        <div class="mt-3">{!! $slider('emblem_size','Tamanho da logo central',80,420,'px') !!}
        {!! $slider('emblem_opacity','Opacidade (visibilidade)',0,100,'%') !!}
        <div class="row"><div class="col-md-6">{!! $slider('emblem_offset_x','Posição Horizontal (X)',-200,200,'px') !!}</div>
        <div class="col-md-6">{!! $slider('emblem_offset_y','Posição Vertical (Y)',-200,200,'px') !!}</div></div>
        {!! $slider('emblem_rotate','Rotação',-180,180,'°') !!}</div>
    </section>

    <section class="nf-cms-card">
        <h3>Plano de Fundo &amp; Contraste das Telas de Acesso</h3>
        <p class="nf-cms-hint">Define a textura do painel institucional e o peso da película sobre a imagem de fundo.</p>
        <p class="form-label">Estilo do plano de fundo</p>
        <div class="nf-presets">
            @foreach (['padrao'=>['Esmeralda Profunda','Degradê verde-esmeralda escuro.','linear-gradient(135deg,#14532d,#04140a)'],'gradiente'=>['Aurora Verde','Degradê quente em verde com alto contraste.','linear-gradient(135deg,#22c55e,#052e16)'],'escuro'=>['Ônix Sólido','Cor sólida em grafite limpo e neutro.','#111613'],'claro'=>['Marfim Claro','Capa clara em marfim, texto grafite.','#eef7ee']] as $valor => [$nome,$desc,$fundo])
                <label class="nf-preset"><input type="radio" name="auth_background_preset" value="{{ $valor }}" @checked($v('auth_background_preset') === $valor)>
                <span class="nf-preset-swatch" style="background:{{ $fundo }}"></span><span><strong class="d-block">{{ $nome }}</strong><small class="nf-cms-hint">{{ $desc }}</small></span></label>
            @endforeach
        </div>
        <div class="mt-3">{!! $slider('auth_overlay','Intensidade da película de leitura',0,90,'%') !!}</div>
        <p class="form-label">Contraste da capa institucional (tema claro / escuro)</p>{!! $seg('auth_tone', $opcoes['auth_tone']) !!}
    </section>

    <section class="nf-cms-card">
        <h3>Textos do Painel Institucional e Formulários</h3>
        <div class="row g-3">
            <div class="col-md-6"><x-ui.input label="Etiqueta superior (Eyebrow)" name="auth_eyebrow" :value="$v('auth_eyebrow')" /></div>
            <div class="col-md-6"><x-ui.input label="Título da coluna esquerda" name="auth_showcase_title" :value="$v('auth_showcase_title')" /></div>
            <div class="col-12"><x-ui.textarea label="Subtítulo institucional da coluna esquerda" name="auth_showcase_subtitle" :value="$v('auth_showcase_subtitle')" rows="2" /></div>
            <div class="col-12"><x-ui.input label="Linha inferior (localização ou segurança)" name="auth_location" :value="$v('auth_location')" /></div>
            @foreach ([['login_title','Título — Login'],['login_subtitle','Subtítulo — Login'],['register_title','Título — Cadastro'],['register_subtitle','Subtítulo — Cadastro'],['forgot_title','Título — Recuperar Senha'],['forgot_subtitle','Subtítulo — Recuperar Senha']] as [$campo,$rotulo])
                <div class="col-md-6"><x-ui.input :label="$rotulo" :name="$campo" :value="$v($campo)" /></div>
            @endforeach
        </div>
        <button class="btn btn-primary rounded-pill px-4 mt-3" type="submit">Salvar alterações</button>
    </section>
</div>

<aside class="nf-cms-card nf-cms-preview">
    <h3>Preview em Tempo Real (Login, Cadastro e Recuperação)</h3>
    <p class="nf-cms-hint">Edições salvas são refletidas aqui e nas telas reais.</p>
    <div class="d-flex flex-wrap gap-2 mb-3">
        @foreach (['login'=>'Login','cadastro'=>'Cadastro','recuperar'=>'Recuperar Senha'] as $tela => $rotulo)
            <button type="button" class="btn btn-sm {{ $tela === 'login' ? 'btn-primary' : 'btn-outline-secondary' }} rounded-pill"
                data-nf-preview-tela="{{ $tela }}" data-nf-preview-url="{{ route('platform.cms.preview', $tela) }}">{{ $rotulo }}</button>
        @endforeach
        <span class="ms-auto d-flex gap-2">
            <button type="button" class="btn btn-sm btn-primary rounded-pill" data-nf-preview-tema="escuro">Escuro</button>
            <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-preview-tema="claro">Claro</button>
        </span>
    </div>
    <div class="nf-cms-preview-frame" id="nf-cms-preview-frame">
        <iframe id="nf-cms-preview" title="Preview em tempo real da tela de acesso" src="{{ route('platform.cms.preview', 'login') }}" loading="lazy" scrolling="no"></iframe>
    </div>
</aside>
</div>
<script>
(function(){
 const f=document.getElementById('nf-cms-preview'),frame=document.getElementById('nf-cms-preview-frame');let tema='escuro';
 function fit(){if(!f||!frame)return;const w=frame.clientWidth,s=w/1280;f.style.transform='scale('+s+')';frame.style.height=(900*s)+'px';}
 fit();window.addEventListener('resize',fit);if(window.ResizeObserver&&frame)new ResizeObserver(fit).observe(frame);
 function load(url){if(f)f.src=url+(url.includes('?')?'&':'?')+'tema='+tema;}
 document.querySelectorAll('[data-nf-preview-tela]').forEach(b=>b.addEventListener('click',()=>{load(b.dataset.nfPreviewUrl);document.querySelectorAll('[data-nf-preview-tela]').forEach(o=>{o.classList.toggle('btn-primary',o===b);o.classList.toggle('btn-outline-secondary',o!==b);});}));
 document.querySelectorAll('[data-nf-preview-tema]').forEach(b=>b.addEventListener('click',()=>{tema=b.dataset.nfPreviewTema;document.querySelectorAll('[data-nf-preview-tema]').forEach(o=>{o.classList.toggle('btn-primary',o===b);o.classList.toggle('btn-outline-secondary',o!==b);});if(f)load(f.src.split('?')[0]);}));
 document.querySelectorAll('input[type=range][data-nf-out]').forEach(r=>r.addEventListener('input',()=>{const o=document.getElementById(r.dataset.nfOut);if(o)o.textContent=r.value+' '+o.textContent.replace(/^[\d-]+\s*/,'');}));
 document.querySelectorAll('[data-nf-drop]').forEach(d=>{const i=d.querySelector('[data-nf-drop-input]');
  ['dragover','dragenter'].forEach(e=>d.addEventListener(e,ev=>{ev.preventDefault();d.classList.add('is-over');}));
  ['dragleave','drop'].forEach(e=>d.addEventListener(e,ev=>{ev.preventDefault();d.classList.remove('is-over');}));
  d.addEventListener('drop',ev=>{if(ev.dataTransfer.files.length){i.files=ev.dataTransfer.files;i.dispatchEvent(new Event('change'));}});
  i.addEventListener('change',()=>{const file=i.files[0];if(!file)return;let img=d.querySelector('[data-nf-drop-img]');if(!img){img=document.createElement('img');img.dataset.nfDropImg='';d.prepend(img);}img.src=URL.createObjectURL(file);});});
 const resets={brand:{brand_logo_size:34,brand_offset_x:0,brand_offset_y:0},emblem:{emblem_size:258,emblem_opacity:100,emblem_offset_x:0,emblem_offset_y:0,emblem_rotate:0}};
 document.querySelectorAll('[data-nf-reset]').forEach(b=>b.addEventListener('click',()=>{Object.entries(resets[b.dataset.nfReset]||{}).forEach(([n,val])=>{const r=document.querySelector('[name="'+n+'"]');if(r){r.value=val;r.dispatchEvent(new Event('input'));}});}));
})();
</script>
