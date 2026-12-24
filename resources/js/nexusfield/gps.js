/*
 * Mapa do campo ao vivo. Exibe imediatamente todos os funcionários ativos da
 * empresa, destaca celulares desligados/sem sinal para prevenção anti-furto,
 * permite alternar Satélite/Ruas, ligar diretamente (`tel:`) e enviar mensagens
 * de verificação persistidas no banco.
 */
import 'leaflet/dist/leaflet.css';
import L from 'leaflet';
import { createBrazilMapEngine } from '../utils/brazilMapEngine';

const CORES = ['#16a34a', '#2563eb', '#0891b2', '#7c3aed', '#b45309', '#be123c'];
const INTERVALO_MINIMO_MS = 30000;

function esc(valor) {
    return String(valor ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function iniciais(nome) {
    const partes = String(nome || '').trim().split(/\s+/).filter(Boolean);
    if (partes.length === 0) return 'NF';
    if (partes.length === 1) return partes[0].slice(0, 2).toUpperCase();
    return (partes[0][0] + partes[partes.length - 1][0]).toUpperCase();
}

function avatarHtml(pessoa, cls = '') {
    if (pessoa.avatar) {
        return `<img class="nf-fr-avatar ${cls}" src="${esc(pessoa.avatar)}" alt="${esc(pessoa.nome)}">`;
    }
    return `<span class="nf-fr-avatar nf-fr-avatar--fallback ${cls}" aria-hidden="true">${esc(iniciais(pessoa.nome))}</span>`;
}

function texto(valor) {
    return document.createTextNode(valor ?? '—');
}

function linha(rotulo, valor) {
    const par = document.createElement('div');
    const forte = document.createElement('strong');
    forte.appendChild(texto(rotulo));
    par.appendChild(forte);
    par.appendChild(document.createTextNode(' '));
    par.appendChild(texto(valor));
    return par;
}

function popup(pessoa, ponto) {
    const caixa = document.createElement('div');
    caixa.className = 'nf-gps-popup';
    const titulo = document.createElement('strong');
    titulo.appendChild(texto(pessoa.nome));
    caixa.appendChild(titulo);
    caixa.appendChild(linha('Ordem:', ponto.ordem));
    caixa.appendChild(linha('Registro:', ponto.tipo));
    if (pessoa.aparelho) {
        caixa.appendChild(linha('Aparelho:', pessoa.aparelho));
    }
    if (pessoa.telefone) {
        caixa.appendChild(linha('Telefone:', pessoa.telefone));
    }
    if (ponto.bateria !== null && ponto.bateria !== undefined) {
        caixa.appendChild(linha('Bateria:', `${ponto.bateria}%`));
    }
    if (pessoa.alerta_motivo) {
        const aviso = document.createElement('div');
        aviso.className = 'text-danger fw-semibold mt-1';
        aviso.appendChild(texto(pessoa.alerta_motivo));
        caixa.appendChild(aviso);
    }
    if (ponto.hora) {
        caixa.appendChild(linha('Quando:', new Date(ponto.hora).toLocaleString('pt-BR')));
    }
    return caixa;
}

function iconeDePessoa(pessoa) {
    return L.divIcon({
        className: `nf-fr-map-pin${pessoa.celular_desligado ? ' is-alert' : ''}`,
        html: pessoa.avatar
            ? `<img src="${esc(pessoa.avatar)}" alt="${esc(pessoa.nome)}">`
            : `<span>${esc(iniciais(pessoa.nome))}</span>`,
        iconSize: [34, 34],
        iconAnchor: [17, 17],
    });
}

export function init() {
    const raiz = document.querySelector('[data-nf-gps]');
    const alvo = document.getElementById('nf-gps-mapa');

    if (!raiz || !alvo) {
        return;
    }

    let equipe = [];
    try {
        equipe = JSON.parse(raiz.dataset.nfGpsDados || '[]');
    } catch {
        equipe = [];
    }

    let ordensAtivas = [];
    try {
        ordensAtivas = JSON.parse(raiz.dataset.nfGpsOrdens || '[]');
    } catch {
        ordensAtivas = [];
    }

    const centros = [
        ...equipe.flatMap((pessoa) => [
            ...pessoa.rota.map((ponto) => [ponto.lat, ponto.lng]),
            ...(pessoa.posicao ? [[pessoa.posicao.lat, pessoa.posicao.lng]] : []),
        ]),
        ...ordensAtivas.map((ord) => [ord.lat, ord.lng]),
    ];

    const mapHost = raiz.querySelector('[data-nf-gps-map-host]');

    const enquadrarEquipe = () => {
        const pts = [
            ...equipe.flatMap((pessoa) => [
                ...pessoa.rota.map((ponto) => [ponto.lat, ponto.lng]),
                ...(pessoa.posicao ? [[pessoa.posicao.lat, pessoa.posicao.lng]] : []),
            ]),
            ...ordensAtivas.map((ord) => [ord.lat, ord.lng]),
        ];
        if (pts.length > 0) {
            engine.map.fitBounds(L.latLngBounds(pts).pad(0.22), { maxZoom: 17 });
        }
    };

    const engine = createBrazilMapEngine({
        mapElement: alvo,
        hostElement: mapHost,
        searchUrl: raiz.dataset.nfGeoSearchUrl || '/gps/geo/buscar',
        reverseUrl: raiz.dataset.nfGeoReverseUrl || '/gps/geo/reverso',
        defaultLayer: 'streets',
        initialCenter: centros[0] ?? [-22.9068, -43.1729],
        initialZoom: centros.length > 0 ? 14 : 12,
        onFitTeam: enquadrarEquipe,
    });

    const mapa = engine.map;
    const camada = L.layerGroup().addTo(mapa);
    const alvos = new Map();
    const porId = new Map();
    let selecionadoId = null;

    const inspectorEl = document.getElementById('nf-gps-inspector');
    const listaEl = document.getElementById('nf-gps-lista');
    const alertPanel = document.getElementById('nf-gps-alert-panel');
    const alertCount = document.getElementById('nf-gps-alert-count');
    const alertGrid = document.getElementById('nf-gps-alert-grid');
    const totalPontosEl = document.getElementById('nf-gps-total-pontos');
    const mesSelectEl = document.getElementById('nf-gps-mes-select');
    const gmTotalEl = document.getElementById('nf-gm-total');
    const gmPendEl = document.getElementById('nf-gm-pendentes');
    const gmJustEl = document.getElementById('nf-gm-justificados');
    const gmTaxaEl = document.getElementById('nf-gm-taxa');
    const gmTbodyEl = document.getElementById('nf-gm-tbody');

    const renderGarantiaMensal = (garantia) => {
        if (!garantia) return;
        if (gmTotalEl) gmTotalEl.textContent = String(garantia.total ?? 0);
        if (gmPendEl) gmPendEl.textContent = String(garantia.pendentes ?? 0);
        if (gmJustEl) gmJustEl.textContent = String(garantia.justificados ?? 0);
        if (gmTaxaEl) gmTaxaEl.textContent = `${garantia.taxa_resposta ?? 0}%`;
        if (!gmTbodyEl) return;

        const registros = Array.isArray(garantia.registros) ? garantia.registros : [];
        if (registros.length === 0) {
            gmTbodyEl.innerHTML = `<tr><td colspan="6" class="text-center nf-text-muted-2 py-3">Nenhum aviso de saída de rota com bateria baixa registrado em ${esc(garantia.mes_label || garantia.mes)}.</td></tr>`;
            return;
        }

        gmTbodyEl.innerHTML = registros.map((alerta) => {
            const dataFmt = alerta.triggered_at ? new Date(alerta.triggered_at).toLocaleString('pt-BR') : '—';
            const canais = Array.isArray(alerta.alert_channel_labels) ? alerta.alert_channel_labels : [];
            const justificado = alerta.status === 'justified';
            return `
                <tr>
                    <td>
                        <span class="nf-mono fw-bold d-block">${esc(alerta.protocol)}</span>
                        <small class="nf-text-muted-2 nf-mono">${esc(dataFmt)}</small>
                    </td>
                    <td>
                        <strong class="d-block">${esc(alerta.technician_name)}</strong>
                        ${alerta.technician_phone_digits
                            ? `<a class="small text-primary text-decoration-none" href="tel:${esc(alerta.technician_phone_digits)}"><i class="fa-solid fa-phone me-1" aria-hidden="true"></i>${esc(alerta.technician_phone)}</a>`
                            : ''}
                    </td>
                    <td>
                        <span class="nf-fr-battery is-low">${esc(alerta.battery_level)}%</span>
                        <div class="small nf-mono nf-text-muted-2 mt-1">${esc(Math.round(alerta.distance_meters || 0).toLocaleString('pt-BR'))} m</div>
                    </td>
                    <td>
                        <div class="small mb-1">${esc(alerta.custom_message)}</div>
                        <div class="d-flex flex-wrap gap-1">
                            <span class="nf-fr-channel-chip${alerta.modal_displayed_at ? ' is-confirmed' : ''}">${alerta.modal_displayed_at ? 'Modal exibido' : 'Aguardando abertura'}</span>
                            ${canais.map((c) => `<span class="nf-fr-channel-chip">${esc(c)}</span>`).join('')}
                        </div>
                    </td>
                    <td>
                        ${alerta.justification
                            ? `<div class="small">${esc(alerta.justification)}</div><small class="${alerta.charger_confirmed ? 'text-success' : 'nf-text-muted-2'}">${alerta.charger_confirmed ? 'Carregador confirmado' : 'Recarga não confirmada'}</small>`
                            : '<span class="small nf-text-muted-2">Aguardando resposta</span>'}
                    </td>
                    <td>
                        <span class="nf-status ${justificado ? 'nf-status-done' : 'nf-status-canceled'}">${esc(alerta.status_label)}</span>
                    </td>
                </tr>
            `;
        }).join('');
    };

    const carregarGarantiaPorMes = async (mes) => {
        const monthlyUrl = raiz.dataset.nfGpsMonthlyUrl;
        if (!monthlyUrl) return;
        try {
            const resp = await fetch(`${monthlyUrl}?mes=${encodeURIComponent(mes)}`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            });
            if (!resp.ok) return;
            const data = await resp.json();
            renderGarantiaMensal(data);
        } catch {
            // Falha silenciosa em oscilação de rede.
        }
    };

    mesSelectEl?.addEventListener('change', () => {
        void carregarGarantiaPorMes(mesSelectEl.value);
    });

    const renderInspector = (pessoa) => {
        if (!inspectorEl || !pessoa) return;
        selecionadoId = String(pessoa.id);
        const batTexto = pessoa.bateria !== null && pessoa.bateria !== undefined ? `${pessoa.bateria}%${pessoa.carregando ? ' (carregando)' : ''}` : 'Não informado';
        const ultimaLeitura = pessoa.atualizado_em ? new Date(pessoa.atualizado_em).toLocaleString('pt-BR') : 'Nunca registrada';
        const coordsTexto = pessoa.posicao ? `${Number(pessoa.posicao.lat).toFixed(6)}, ${Number(pessoa.posicao.lng).toFixed(6)}` : 'Sem coordenadas registradas';

        inspectorEl.innerHTML = `
            <div class="nf-gps-inspector-head">
                <div class="d-flex align-items-center gap-3 min-w-0">
                    ${avatarHtml(pessoa, 'is-lg')}
                    <div class="min-w-0">
                        <div class="d-flex align-items-center flex-wrap gap-2">
                            <h4 class="h6 fw-bold mb-0">${esc(pessoa.nome)}</h4>
                            <span class="nf-gps-state-pill ${pessoa.celular_desligado ? 'is-offline' : 'is-online'}">
                                ${pessoa.celular_desligado ? 'ALERTA / SEM SINAL' : 'ONLINE EM CAMPO'}
                            </span>
                        </div>
                        <p class="small nf-text-muted-2 mb-0">${esc(pessoa.funcao)} · ${esc(pessoa.aparelho || 'Aparelho não informado')}</p>
                        ${pessoa.alerta_motivo ? `<p class="small text-danger fw-semibold mb-0 mt-1"><i class="fa-solid fa-triangle-exclamation me-1" aria-hidden="true"></i>${esc(pessoa.alerta_motivo)}</p>` : ''}
                        ${pessoa.alerta_rota_bateria ? `<p class="small text-danger fw-semibold mb-0 mt-1"><i class="fa-solid fa-battery-quarter me-1" aria-hidden="true"></i>Alerta ${esc(pessoa.alerta_rota_bateria.protocol)}: fora de rota (${esc(Math.round(pessoa.alerta_rota_bateria.distance_meters))} m) com bateria em ${esc(pessoa.alerta_rota_bateria.battery_level)}%</p>` : ''}
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    ${pessoa.telefone_digitos
                        ? `<a class="btn btn-sm ${pessoa.celular_desligado ? 'btn-danger' : 'btn-primary'} rounded-pill" href="tel:${esc(pessoa.telefone_digitos)}"><i class="fa-solid fa-phone me-1" aria-hidden="true"></i>Ligar agora (${esc(pessoa.telefone)})</a>`
                        : '<span class="small nf-text-muted-2 align-self-center">Sem telefone</span>'}
                    ${pessoa.google_maps_url
                        ? `<a class="btn btn-sm btn-outline-secondary rounded-pill" href="${esc(pessoa.google_maps_url)}" target="_blank" rel="noopener"><i class="fa-solid fa-diamond-turn-right me-1" aria-hidden="true"></i>Google Maps</a>`
                        : ''}
                    ${pessoa.ficha_url
                        ? `<a class="btn btn-sm btn-outline-secondary rounded-pill" href="${esc(pessoa.ficha_url)}"><i class="fa-solid fa-id-card me-1" aria-hidden="true"></i>Ficha completa</a>`
                        : ''}
                </div>
            </div>
            <div class="nf-gps-inspector-grid mt-3">
                <div><small class="nf-text-muted-2 d-block">Posição atual (satélite)</small><strong class="nf-mono small">${esc(coordsTexto)}</strong></div>
                <div><small class="nf-text-muted-2 d-block">Endereço real (rua / viela / comunidade)</small><strong class="small" id="nf-gps-inspector-addr">${pessoa.posicao ? 'Consultando endereço real…' : 'Sem coordenadas'}</strong></div>
                <div><small class="nf-text-muted-2 d-block">Última atualização</small><strong class="nf-mono small">${esc(ultimaLeitura)}</strong></div>
                <div><small class="nf-text-muted-2 d-block">Bateria do celular</small><strong class="nf-mono small">${esc(batTexto)}</strong></div>
                <div><small class="nf-text-muted-2 d-block">Ordem atual</small><strong class="small">${pessoa.ordem_atual ? esc(`${pessoa.ordem_atual.numero} — ${pessoa.ordem_atual.cliente}`) : 'Nenhuma ordem ativa'}</strong></div>
            </div>
            <form class="mt-3 pt-3 border-top border-nf-line" id="nf-gps-msg-form" data-tech-id="${esc(pessoa.id)}">
                <label class="form-label small fw-semibold" for="nf-gps-msg-text">Enviar solicitação de verificação ao celular do funcionário</label>
                <div class="d-flex flex-column flex-sm-row gap-2">
                    <input type="text" class="form-control form-control-sm" id="nf-gps-msg-text" maxlength="1000" required
                        placeholder="Ex.: Favor confirmar sua localização atual imediatamente.">
                    <button type="submit" class="btn btn-sm btn-primary rounded-pill px-3 text-nowrap">
                        <i class="fa-solid fa-paper-plane me-1" aria-hidden="true"></i>Enviar alerta
                    </button>
                </div>
                <p class="small mb-0 mt-1" id="nf-gps-msg-feedback" hidden></p>
            </form>
        `;

        const form = document.getElementById('nf-gps-msg-form');
        const feedback = document.getElementById('nf-gps-msg-feedback');

        if (pessoa.posicao) {
            const addrEl = document.getElementById('nf-gps-inspector-addr');
            void engine.resolveAddress(pessoa.posicao.lat, pessoa.posicao.lng).then((addr) => {
                if (!addr) {
                    if (addrEl) addrEl.textContent = 'Provedor indisponível no momento';
                    return;
                }
                if (addrEl) {
                    const viaTag = addr.tipo_via ? `[${addr.tipo_via}] ` : '';
                    addrEl.textContent = `${viaTag}${addr.endereco_completo}`;
                }
                engine.showHudAddress(addr);
            });
        }
        form?.addEventListener('submit', async (ev) => {
            ev.preventDefault();
            const txt = document.getElementById('nf-gps-msg-text');
            const message = txt ? txt.value.trim() : '';
            if (message.length < 3) return;
            try {
                const resp = await fetch(raiz.dataset.nfGpsMsgUrl || '/campo/mensagens', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': raiz.dataset.nfGpsToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        technician_id: Number(pessoa.id),
                        message,
                    }),
                });
                const json = await resp.json().catch(() => ({}));
                if (!resp.ok) throw new Error(json.message || 'Falha ao enviar alerta.');
                if (txt) txt.value = '';
                if (feedback) {
                    feedback.className = 'small text-success mb-0 mt-1';
                    feedback.textContent = json.mensagem || 'Mensagem enviada e salva no histórico.';
                    feedback.hidden = false;
                }
            } catch (err) {
                if (feedback) {
                    feedback.className = 'small text-danger mb-0 mt-1';
                    feedback.textContent = err instanceof Error ? err.message : 'Erro ao enviar mensagem.';
                    feedback.hidden = false;
                }
            }
        });
    };

    const renderAlertas = (lista) => {
        if (!alertPanel || !alertGrid || !alertCount) return;
        const desligados = lista.filter((t) => t.celular_desligado);
        alertCount.textContent = String(desligados.length);
        alertPanel.hidden = desligados.length === 0;
        alertGrid.innerHTML = desligados.map((alerta) => `
            <div class="nf-gps-alert-card">
                <div class="d-flex align-items-center gap-2 min-w-0">
                    ${avatarHtml(alerta)}
                    <div class="min-w-0">
                        <strong class="d-block text-truncate">${esc(alerta.nome)}</strong>
                        <span class="small text-danger d-block">${esc(alerta.alerta_motivo)}</span>
                        <span class="small nf-text-muted-2 d-block">${esc(alerta.aparelho || 'Aparelho N/D')}${alerta.bateria !== null && alerta.bateria !== undefined ? ` · Bateria ${esc(alerta.bateria)}%` : ''}</span>
                    </div>
                </div>
                <div class="d-flex gap-1 flex-wrap mt-2">
                    ${alerta.telefone_digitos
                        ? `<a class="btn btn-sm btn-danger rounded-pill flex-fill" href="tel:${esc(alerta.telefone_digitos)}"><i class="fa-solid fa-phone me-1" aria-hidden="true"></i>Ligar ${esc(alerta.telefone)}</a>`
                        : '<span class="small nf-text-muted-2 align-self-center">Sem telefone cadastrado</span>'}
                    <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" data-nf-gps-foco="${esc(alerta.id)}">Ver dados</button>
                </div>
            </div>
        `).join('');
    };

    const renderListaLateral = (lista) => {
        if (!listaEl) return;
        listaEl.innerHTML = lista.map((t) => `
            <li>
                <div class="nf-gps-pessoa-wrap${t.celular_desligado ? ' is-alert' : ''}">
                    <button type="button" class="nf-gps-pessoa d-flex align-items-center gap-2 text-start" data-nf-gps-foco="${esc(t.id)}">
                        ${avatarHtml(t)}
                        <span class="min-w-0 flex-grow-1">
                            <span class="d-flex justify-content-between align-items-center gap-1">
                                <span class="nf-gps-pessoa-nome text-truncate">${esc(t.nome)}</span>
                                <span class="nf-gps-state-pill ${t.celular_desligado ? 'is-offline' : 'is-online'}">${t.celular_desligado ? 'Alerta' : 'Online'}</span>
                            </span>
                            <span class="nf-gps-pessoa-meta d-block text-truncate">${esc(t.aparelho || t.funcao)}${t.telefone ? ` · ${esc(t.telefone)}` : ''}</span>
                            <span class="nf-gps-pessoa-meta d-block">
                                ${t.rota.length} ${t.rota.length === 1 ? 'ponto' : 'pontos'}
                                ${t.bateria !== null && t.bateria !== undefined ? ` · <i class="fa-solid fa-battery-three-quarters" aria-hidden="true"></i> ${esc(t.bateria)}%` : ''}
                                ${t.alerta_motivo ? ` · <span class="text-danger">${esc(t.alerta_motivo)}</span>` : ''}
                            </span>
                        </span>
                    </button>
                </div>
            </li>
        `).join('');
    };

    function renderizarEquipe(lista, ordens = ordensAtivas) {
        equipe = lista;
        ordensAtivas = Array.isArray(ordens) ? ordens : [];
        camada.clearLayers();
        alvos.clear();
        porId.clear();

        ordensAtivas.forEach((ord) => {
            const ordIcon = L.divIcon({
                className: 'nf-fr-order-pin',
                html: '<i class="fa-solid fa-wrench" aria-hidden="true"></i>',
                iconSize: [28, 28],
                iconAnchor: [14, 14],
            });
            L.marker([ord.lat, ord.lng], { icon: ordIcon })
                .bindPopup(
                    `<div class="nf-gps-popup">`
                    + `<strong>${esc(ord.numero)} — ${esc(ord.cliente)}</strong>`
                    + `<div class="small">${esc(ord.titulo)}</div>`
                    + `<div><strong>Status:</strong> ${esc(ord.status_label)}</div>`
                    + `${ord.tecnico_nome ? `<div><strong>Técnico:</strong> ${esc(ord.tecnico_nome)}</div>` : ''}`
                    + `${ord.endereco ? `<div class="small mt-1">${esc(ord.endereco)}</div>` : ''}`
                    + `<div class="mt-2"><a class="btn btn-sm btn-primary rounded-pill py-0 px-2" href="${esc(ord.url)}">Abrir ordem</a></div>`
                    + `</div>`,
                )
                .addTo(camada);
        });

        let total = 0;
        lista.forEach((pessoa, indice) => {
            porId.set(String(pessoa.id), pessoa);
            total += Array.isArray(pessoa.rota) ? pessoa.rota.length : 0;

            const cor = CORES[indice % CORES.length];
            const pontos = pessoa.rota.map((ponto) => [ponto.lat, ponto.lng]);

            if (pontos.length > 1) {
                L.polyline(pontos, { color: cor, weight: 3, opacity: 0.82 }).addTo(camada);
            }

            pessoa.rota.forEach((ponto) => {
                L.circleMarker([ponto.lat, ponto.lng], {
                    radius: ponto.offline_sync ? 4.5 : (ponto.tipo === 'Percurso GPS' ? 3.5 : 5.5),
                    color: ponto.offline_sync ? '#f59e0b' : cor,
                    weight: 2,
                    fillColor: ponto.offline_sync ? '#f59e0b' : cor,
                    fillOpacity: 0.4,
                })
                    .bindPopup(popup(pessoa, ponto))
                    .addTo(camada);
            });

            const posicao = pessoa.posicao
                ?? (pessoa.rota.length > 0
                    ? { lat: pessoa.rota[pessoa.rota.length - 1].lat, lng: pessoa.rota[pessoa.rota.length - 1].lng }
                    : null);

            if (!posicao) {
                return;
            }

            const marcador = L.marker([posicao.lat, posicao.lng], { icon: iconeDePessoa(pessoa) })
                .bindPopup(popup(pessoa, {
                    ordem: 'Posição em tempo real',
                    tipo: pessoa.funcao,
                    bateria: pessoa.bateria,
                    hora: pessoa.atualizado_em,
                }))
                .on('click', () => renderInspector(pessoa))
                .addTo(camada);

            alvos.set(String(pessoa.id), { posicao, marcador });
        });

        if (totalPontosEl) {
            totalPontosEl.textContent = `${total} ${total === 1 ? 'ponto registrado' : 'pontos registrados'}`;
        }

        renderAlertas(lista);
        renderListaLateral(lista);

        if (selecionadoId && porId.has(selecionadoId)) {
            const ativo = document.activeElement;
            if (!ativo || ativo.id !== 'nf-gps-msg-text') {
                renderInspector(porId.get(selecionadoId));
            }
        }
    }

    renderizarEquipe(equipe);

    // Atualização automática a cada 15s para a empresa acompanhar em tempo real.
    const urlAoVivo = raiz.dataset.nfGpsLive;
    if (urlAoVivo) {
        window.setInterval(async () => {
            if (document.hidden) return;
            try {
                const mesParam = mesSelectEl && mesSelectEl.value ? `?mes=${encodeURIComponent(mesSelectEl.value)}` : '';
                const resp = await fetch(`${urlAoVivo}${mesParam}`, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                });
                if (!resp.ok) return;
                const payload = await resp.json();
                if (Array.isArray(payload.tecnicos)) {
                    renderizarEquipe(payload.tecnicos, Array.isArray(payload.ordens_ativas) ? payload.ordens_ativas : ordensAtivas);
                }
                if (payload.garantia_mensal) {
                    renderGarantiaMensal(payload.garantia_mensal);
                }
            } catch {
                // Silencioso em oscilação de rede.
            }
        }, 15000);
    }

    if (centros.length > 1) {
        mapa.fitBounds(L.latLngBounds(centros).pad(0.2));
    }

    raiz.addEventListener('click', (ev) => {
        const botao = ev.target.closest('[data-nf-gps-foco]');
        if (!botao) return;
        const id = String(botao.dataset.nfGpsFoco);
        const pessoa = porId.get(id);
        if (pessoa) {
            renderInspector(pessoa);
        }
        const alvoPessoa = alvos.get(id);
        if (alvoPessoa) {
            engine.flyToCoords(alvoPessoa.posicao.lat, alvoPessoa.posicao.lng, 18);
            alvoPessoa.marcador.openPopup();
        }
    });

    const status = raiz.querySelector('[data-nf-gps-status]');
    const botaoCompartilhar = raiz.querySelector('[data-nf-gps-compartilhar]');

    function avisar(mensagem) {
        if (!status) {
            return;
        }
        status.textContent = mensagem;
        status.hidden = false;
    }

    if (!botaoCompartilhar || !navigator.geolocation) {
        return;
    }

    let observador = null;
    let ultimoEnvio = 0;

    async function enviar(coordenadas) {
        if (Date.now() - ultimoEnvio < INTERVALO_MINIMO_MS) {
            return;
        }
        ultimoEnvio = Date.now();
        try {
            const resposta = await fetch(raiz.dataset.nfGpsUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': raiz.dataset.nfGpsToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    latitude: coordenadas.latitude,
                    longitude: coordenadas.longitude,
                }),
            });
            if (!resposta.ok) {
                throw new Error('falha ao registrar');
            }
            avisar('Sua posição foi atualizada no mapa da empresa.');
        } catch {
            avisar('Não foi possível registrar sua posição. Tentaremos de novo na próxima leitura.');
        }
    }

    botaoCompartilhar.addEventListener('click', () => {
        if (observador !== null) {
            navigator.geolocation.clearWatch(observador);
            observador = null;
            botaoCompartilhar.setAttribute('aria-pressed', 'false');
            avisar('Compartilhamento interrompido.');
            return;
        }
        observador = navigator.geolocation.watchPosition(
            (posicao) => enviar(posicao.coords),
            () => avisar('O navegador não conseguiu ler a sua posição.'),
            { enableHighAccuracy: true, maximumAge: 30000, timeout: 15000 },
        );
        botaoCompartilhar.setAttribute('aria-pressed', 'true');
        avisar('Compartilhamento ativo. Sua posição será atualizada no mapa.');
    });
}
