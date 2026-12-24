/*
 * Entrada JavaScript do NEXUS-FIELD.
 *
 * jQuery entra antes de Toastr e Summernote porque os dois são UMD e procuram
 * `window.jQuery` no instante em que são avaliados. AdminLTE 4 cuida da
 * estrutura (sidebar, treeview, card) e Bootstrap 5 dos componentes; nossa
 * camada `Nf` expõe tema, notificação e diálogo — os únicos caminhos permitidos
 * para avisar e confirmar na tela.
 */
import './nexusfield/jquery-global';
import 'bootstrap';
import 'admin-lte';

import * as theme from './nexusfield/theme';
import { toast } from './nexusfield/notify';
import { confirmDialog, infoDialog, promptDialog } from './nexusfield/dialog';
import * as forms from './nexusfield/forms';
import * as flash from './nexusfield/flash';
import * as passwords from './nexusfield/passwords';
import * as sessao from './nexusfield/session';
import * as confirmacao from './nexusfield/confirm';
import * as listas from './nexusfield/listas';
import * as checkin from './nexusfield/checkin';
import * as menu from './nexusfield/menu';
import * as prefetch from './nexusfield/prefetch';
import * as preloader from './nexusfield/preloader';

window.Nf = {
    theme,
    toast,
    confirm: confirmDialog,
    prompt: promptDialog,
    alert: infoDialog,
};

theme.init();
forms.init();
flash.init();
passwords.init();
sessao.init();
confirmacao.init();
listas.init();
checkin.init();
menu.init();
prefetch.init();
preloader.init();

/*
 * O editor rico (Summernote) só entra nas telas que têm campo de texto longo
 * marcado com `data-nf-editor`: o restante do painel não baixa o pacote.
 */
if (document.querySelector('textarea[data-nf-editor]')) {
    import('./nexusfield/editor').then((modulo) => modulo.init());
}

/*
 * O calendário é o único peso da tela que nenhuma outra página usa. Ele entra sob
 * demanda, quando existe um quadro montado: o login, o painel e as listagens
 * continuam baixando o pacote de sempre, e só a agenda paga pelos plugins do
 * FullCalendar.
 */
if (document.querySelector('[data-nf-agenda]')) {
    import('./nexusfield/agenda').then((modulo) => modulo.init());
}

/*
 * O mapa é o outro peso sob demanda: Leaflet e a base do OSM entram só na tela
 * de GPS. As outras páginas continuam com o pacote enxuto de sempre.
 */
import { init as initCommandPalette } from './nexusfield/command-palette';

if (document.querySelector('[data-nf-gps]')) {
    import('./nexusfield/gps').then((modulo) => modulo.init());
}

if (document.querySelector('[data-nf-cms-root]')) {
    import('./nexusfield/cms').then((modulo) => modulo.init());
}

if (document.querySelector('[data-nf-field-radar], [data-nf-field-app]')) {
    import('./nexusfield/field-radar').then((modulo) => modulo.init());
}

if (document.querySelector('[data-nf-profile-page]')) {
    import('./nexusfield/profile').then((modulo) => modulo.init());
}

initCommandPalette();

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch(() => {});
    });
}
