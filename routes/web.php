<?php

use App\Http\Controllers\Agenda\AgendaController;
use App\Http\Controllers\Audit\AuditController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\ProfileController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Billing\PaymentWebhookController;
use App\Http\Controllers\Billing\SubscriptionController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\ServiceCategoryController;
use App\Http\Controllers\Catalog\ServiceController;
use App\Http\Controllers\Clients\AddressController;
use App\Http\Controllers\Clients\ClientContactController;
use App\Http\Controllers\Clients\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Deploy\CronController;
use App\Http\Controllers\Deploy\ReadinessController;
use App\Http\Controllers\Field\GpsController;
use App\Http\Controllers\Finance\FinancialRecordController;
use App\Http\Controllers\Finance\PaymentController;
use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Orders\CheckinController;
use App\Http\Controllers\Orders\OrderAssignmentController;
use App\Http\Controllers\Orders\OrderController;
use App\Http\Controllers\Orders\OrderItemController;
use App\Http\Controllers\Organization\BranchController;
use App\Http\Controllers\Organization\CompanyRegistrationController;
use App\Http\Controllers\Organization\DepartmentController;
use App\Http\Controllers\Organization\EmploymentController;
use App\Http\Controllers\Organization\OrganizationController;
use App\Http\Controllers\Organization\PositionController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\Platform\CmsController;
use App\Http\Controllers\Platform\PlatformPlanController;
use App\Http\Controllers\Platform\PlatformSystemController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Settings\BackupController;
use App\Http\Controllers\Settings\SettingController;
use App\Http\Controllers\Stock\MovementController;
use App\Http\Controllers\System\CacheController;
use App\Http\Controllers\Technicians\SpecialtyController;
use App\Http\Controllers\Technicians\TeamController;
use App\Http\Controllers\Technicians\TechnicianAddressController;
use App\Http\Controllers\Technicians\TechnicianController;
use App\Http\Controllers\Tickets\TicketCommentController;
use App\Http\Controllers\Tickets\TicketController;
use App\Http\Controllers\Users\RoleController;
use App\Http\Controllers\Users\UserController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', [WelcomeController::class, 'index'])->name('welcome');
Route::get('planos', [PlanController::class, 'index'])->name('plans.index');
Route::get('health/readiness', ReadinessController::class)->middleware('throttle:30,1')->name('health.readiness');

// Webhook público de confirmação de pagamento (autenticado por HMAC, sem CSRF/JWT).
Route::post('webhooks/payments/{gateway}', PaymentWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.payments');

// Vercel Cron -> GET /cron/schedule com Authorization: Bearer $CRON_SECRET.
// Fora dos grupos `guest` e `auth`: quem autoriza é o segredo, não a sessão.
Route::get('cron/schedule', CronController::class)
    ->middleware('throttle:10,1')
    ->name('cron.schedule');

// A confirmação por e-mail é um endpoint com token, não uma tela: pode ser
// aberta fora da sessão que iniciou o pedido. Depois dela, o fluxo volta para
// o painel autenticado em Cadastros › Empresas.
Route::get('cadastros/empresas/confirmar/{token}', [CompanyRegistrationController::class, 'confirmarToken'])
    ->middleware('throttle:10,1')->name('registration.confirm');

Route::middleware('guest')->group(function () {
    // O middleware `no-store` entra no grupo `web` inteiro: a porta de entrada
    // não volta do bfcache com o que a sessão anterior tinha digitado.
    Route::get('login', [LoginController::class, 'create'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->middleware('throttle:10,1');
    Route::get('login/2fa', [TwoFactorController::class, 'challenge'])->name('two-factor.challenge');
    Route::post('login/2fa', [TwoFactorController::class, 'verify'])->middleware('throttle:10,1')->name('two-factor.verify');

    // Cadastro de acesso de site comum: separado do cadastro de empresas, que
    // só existe dentro do painel em Cadastros › Empresas.
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:6,1')->name('register.store');

    Route::get('forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [PasswordResetController::class, 'email'])->name('password.email')->middleware('throttle:5,1');
    Route::get('reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('reset-password', [PasswordResetController::class, 'update'])->name('password.update')->middleware('throttle:10,1');

    // Aliases em português: quem digita ou compartilha o caminho em pt-BR
    // chega à mesma tela, sem página não encontrada.
    Route::redirect('entrar', '/login');
    Route::redirect('cadastro', '/register');
    Route::redirect('recuperar-senha', '/forgot-password');
    Route::get('redefinir-senha/{token}', fn (string $token) => redirect('/reset-password/'.$token));
});

// Aliases seguros de caminhos comuns (pt-BR/inglês) para as telas reais.
// São apenas redirecionamentos GET: autenticação, permissão e plano continuam
// sendo aplicados na rota de destino.
foreach ([
    'inicio' => '/',
    'home' => '/',
    'precos' => '/planos',
    'pricing' => '/planos',
    'painel' => '/dashboard',
    'ordens-de-servico' => '/ordens',
    'orders' => '/ordens',
    'clientes' => '/clientes',
    'clients' => '/clientes',
    'chamados' => '/chamados',
    'tickets' => '/chamados',
    'financeiro' => '/financeiro',
    'financial' => '/financeiro',
    'configuracoes' => '/configuracoes',
    'settings' => '/configuracoes',
    'perfil' => '/perfil',
    'profile' => '/perfil',
    'notificacoes' => '/notificacoes',
    'notifications' => '/notificacoes',
    'relatorios' => '/relatorios',
    'reports' => '/relatorios',
    'usuarios' => '/usuarios',
    'users' => '/usuarios',
    'aplicativo-de-campo' => '/campo',
    'field' => '/campo',
] as $alias => $destino) {
    if ('/'.$alias !== $destino) {
        Route::redirect($alias, $destino);
    }
}

Route::post('logout', [LoginController::class, 'destroy'])->name('logout')->middleware('auth');

/*
 * Cache compilado é coisa da instalação, não da empresa: por isso esta rota
 * fica fora do grupo `company` e só aceita a conta raiz. POST com CSRF e
 * throttle curto — limpar tudo custa caro e não pode virar diversão de bot.
 */
Route::post('sistema/cache/limpar', [CacheController::class, 'clear'])
    ->middleware(['auth', 'root', 'throttle:5,1'])
    ->name('system.cache.clear');

Route::middleware(['auth', 'company'])->group(function () {
    // Rotas sempre acessíveis (inclusive para contas recém-cadastradas em `pending_payment`).
    Route::prefix('assinatura')->name('billing.')->group(function () {
        Route::get('/', [SubscriptionController::class, 'index'])->name('index');
        Route::post('checkout', [SubscriptionController::class, 'checkout'])
            ->middleware('throttle:15,1')
            ->name('checkout');
        Route::get('pagamento/{pagamento}', [SubscriptionController::class, 'showPayment'])->name('payment');
        Route::post('pagamento/{pagamento}/confirmar', [SubscriptionController::class, 'confirmSandbox'])
            ->middleware('throttle:10,1')
            ->name('sandbox.confirm');
        Route::post('cancelar', [SubscriptionController::class, 'cancel'])
            ->middleware('throttle:5,1')
            ->name('cancel');
    });

    // Painel exclusivo da conta raiz: gestão de planos comerciais e assinaturas.
    Route::prefix('plataforma')->name('platform.')->middleware('root')->group(function () {
        Route::prefix('planos')->name('plans.')->group(function () {
            Route::get('/', [PlatformPlanController::class, 'index'])->name('index');
            Route::get('novo', [PlatformPlanController::class, 'create'])->name('create');
            Route::post('/', [PlatformPlanController::class, 'store'])->name('store');
            Route::get('{plano}/editar', [PlatformPlanController::class, 'edit'])->name('edit');
            Route::put('{plano}', [PlatformPlanController::class, 'update'])->name('update');
        });

        Route::prefix('assinaturas')->name('subscriptions.')->group(function () {
            Route::get('/', [PlatformPlanController::class, 'subscriptions'])->name('index');
            Route::put('{empresa}', [PlatformPlanController::class, 'updateSubscription'])->name('update');
        });

        Route::post('webhooks/{evento}/reprocessar', [PlatformPlanController::class, 'reprocessWebhook'])
            ->name('webhooks.reprocess');

        Route::get('rotas', [PlatformSystemController::class, 'routes'])->name('routes.index');
        Route::get('status', [PlatformSystemController::class, 'status'])->name('status.index');
        Route::get('seguranca', [PlatformSystemController::class, 'security'])->name('security.index');
    });

    // CMS & Preloader (compatível com /cms?aba=preloader, exclusivo da conta raiz).
    Route::middleware('root')->group(function () {
        Route::get('cms', [CmsController::class, 'index'])->name('platform.cms.index');
        Route::put('cms/preloader', [CmsController::class, 'updatePreloader'])->name('platform.cms.preloader.update');
        Route::get('cms/preview/{tela}', [CmsController::class, 'preview'])->whereIn('tela', ['login', 'cadastro', 'recuperar'])->name('platform.cms.preview');
        Route::post('cms/{secao}/restaurar', [CmsController::class, 'restore'])->whereIn('secao', ['preloader', 'acesso', 'aparencia', 'boas-vindas', 'precos', 'rodape'])->name('platform.cms.restore');
        Route::put('cms/{secao}', [CmsController::class, 'updateSection'])->whereIn('secao', ['acesso', 'aparencia', 'boas-vindas', 'precos', 'rodape'])->name('platform.cms.section.update');
    });

    /*
     * O espelho. Nenhuma permissão no caminho: perfil é a única coisa que pertence
     * de fato a quem está logado, e continua acessível mesmo antes do pagamento.
     */
    Route::prefix('perfil')->name('profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'show'])->name('show');
        Route::put('/', [ProfileController::class, 'update'])->name('update');
        Route::put('chave', [ProfileController::class, 'email'])->name('email');
        Route::put('senha', [ProfileController::class, 'password'])->name('password');
        Route::post('2fa/ativar', [TwoFactorController::class, 'enable'])->middleware('throttle:5,1')->name('two-factor.enable');
        Route::post('2fa/confirmar', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
        Route::post('2fa/cancelar', [TwoFactorController::class, 'cancel'])->middleware('throttle:10,1')->name('two-factor.cancel');
        Route::delete('2fa', [TwoFactorController::class, 'disable'])->middleware('throttle:5,1')->name('two-factor.disable');
    });

    // Tudo abaixo exige assinatura ativa (contas novas sem pagamento são redirecionadas para /assinatura).
    Route::middleware('subscribed')->group(function () {
        Route::get('dashboard', DashboardController::class)
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        /*
         * Cadastro de empresas: uma etapa da área autenticada, em Cadastros ›
         * Empresas. Não há atalho na página inicial nem nas telas de acesso; quem
         * abre o formulário já tem sessão e a permissão organization.create.
         */
        Route::prefix('cadastros/empresas')->name('cadastro.')
            ->middleware('permission:organization.create')
            ->group(function () {
                Route::get('/', [CompanyRegistrationController::class, 'create'])->name('create');
                Route::post('/', [CompanyRegistrationController::class, 'store'])->middleware('throttle:6,1')->name('store');
                Route::get('confirmar', [CompanyRegistrationController::class, 'confirmar'])->name('confirmar');
                Route::get('documentos', [CompanyRegistrationController::class, 'documentos'])->name('documentos');
                Route::post('documentos', [CompanyRegistrationController::class, 'anexar'])
                    ->middleware('throttle:20,1')->name('documentos.anexar');
                Route::post('aceitar', [CompanyRegistrationController::class, 'aceitar'])->name('aceitar');
                Route::post('enviar', [CompanyRegistrationController::class, 'submeter'])->name('enviar');
                Route::get('enviado/{protocolo}', [CompanyRegistrationController::class, 'enviado'])
                    ->middleware('signed')
                    ->name('enviado');
            });

        Route::prefix('ordens')->name('orders.')->middleware('plan.feature:orders')->group(function () {
            // Literal antes de parametrizado: `ordens/nova` é a tela de cadastro, não
            // a ficha da ordem de código "nova".
            Route::middleware('permission:orders.view')->group(function () {
                Route::get('/', [OrderController::class, 'index'])->name('index');

                Route::get('exportar', [OrderController::class, 'export'])
                    ->middleware('permission:orders.export')
                    ->name('export');
            });

            Route::middleware('permission:orders.create')->group(function () {
                Route::get('nova', [OrderController::class, 'create'])->name('create');
                Route::post('/', [OrderController::class, 'store'])->name('store');
            });

            // Quem move a ordem no campo (execute) também ajusta os dados dela
            // (update); aprovar e cancelar, porém, é decisão de outro nível e fica
            // dentro do controlador, não na rota.
            Route::middleware('permission:orders.update,orders.execute')->group(function () {
                Route::get('{ordem}/editar', [OrderController::class, 'edit'])->name('edit');
                Route::put('{ordem}', [OrderController::class, 'update'])->name('update');
                Route::put('{ordem}/estado', [OrderController::class, 'mudarStatus'])->name('status');

                Route::post('{ordem}/itens', [OrderItemController::class, 'store'])->name('items.store');
                Route::put('{ordem}/itens/{item}', [OrderItemController::class, 'update'])->name('items.update');
                Route::delete('{ordem}/itens/{item}', [OrderItemController::class, 'destroy'])->name('items.destroy');

                Route::post('{ordem}/tecnicos', [OrderAssignmentController::class, 'store'])->name('assignments.store');
                Route::delete('{ordem}/tecnicos/{tecnico}', [OrderAssignmentController::class, 'destroy'])->name('assignments.destroy');

                // Registrar presença é conduzir a execução: `orders.execute`. Quem é o
                // técnico da passagem, porém, não vem do formulário — vem da ficha de
                // quem está logado, e a resposta para quem não tem ficha de técnico é
                // dada dentro do controlador, com a permissão de aprovação no meio.
                Route::post('{ordem}/chegada', [CheckinController::class, 'store'])->name('checkin');
            });

            // Cobrar a ordem é escrever no financeiro, não no quadro: a rota mora em
            // `ordens/` porque o link nasce na ficha da OS, e a permissão pedida é a da
            // conta (`financial.create`), não a de mexer em ordem.
            Route::post('{ordem}/cobranca', [FinancialRecordController::class, 'cobrar'])
                ->middleware('permission:financial.create')
                ->name('charge');

            Route::delete('{ordem}', [OrderController::class, 'destroy'])
                ->middleware('permission:orders.delete')
                ->name('destroy');

            Route::get('{ordem}', [OrderController::class, 'show'])
                ->middleware('permission:orders.view')
                ->name('show');
        });

        /*
         * As passagens do campo têm tela própria porque a pergunta do escritório não é
         * "o que está escrito nesta ordem?", é "quem esteve onde, quando e por quanto
         * tempo?". A chegada continua aninhada na ordem (`ordens/{ordem}/chegada`),
         * porque é ela que responde pelo endereço medido; a saída é do registro, porque
         * uma ordem pode ter dois técnicos em campo ao mesmo tempo.
         */
        Route::prefix('visitas')->name('checkins.')->middleware('plan.feature:orders')->group(function () {
            Route::get('/', [CheckinController::class, 'index'])
                ->middleware('permission:orders.view')
                ->name('index');

            Route::get('exportar', [CheckinController::class, 'export'])
                ->middleware('permission:orders.export')
                ->name('export');

            // Fechar a passagem é ato de quem conduziu a execução — ou de quem responde
            // pela escala, que é o degrau acima. O supervisor aprova a ordem mas não
            // conduz o próprio campo, e ainda assim precisa poder encerrar uma visita
            // que ficou aberta num celular sem bateria.
            Route::patch('{visita}/saida', [CheckinController::class, 'checkout'])
                ->middleware('permission:orders.execute,orders.approve')
                ->name('checkout');
        });

        /*
         * O mapa é a leitura do campo, não uma tela de configuração: quem pode ver
         * as visitas pode ver a rota. A escrita da própria posição é mais estreita —
         * só quem tem ficha de técnico e com limites de requisição, porque vira
         * atualização frequente no celular.
         */
        Route::prefix('gps')->name('gps.')->middleware('plan.feature:gps')->group(function () {
            Route::get('/', [GpsController::class, 'index'])
                ->middleware('permission:orders.view')
                ->name('index');

            Route::get('ao-vivo', [GpsController::class, 'live'])
                ->middleware(['permission:orders.view', 'throttle:60,1'])
                ->name('live');

            Route::get('alertas-mensais', [GpsController::class, 'monthlyAlerts'])
                ->middleware(['permission:orders.view', 'throttle:60,1'])
                ->name('monthly-alerts');

            Route::get('geo/buscar', [GpsController::class, 'geocodeSearch'])
                ->middleware(['permission:orders.view', 'throttle:60,1'])
                ->name('geo.search');

            Route::get('geo/reverso', [GpsController::class, 'geocodeReverse'])
                ->middleware(['permission:orders.view', 'throttle:60,1'])
                ->name('geo.reverse');

            Route::post('localizacao', [GpsController::class, 'localizacao'])
                ->middleware('throttle:30,1')
                ->name('localizacao');

            Route::post('sincronizar', [GpsController::class, 'syncOffline'])
                ->middleware('throttle:30,1')
                ->name('sync');

            Route::get('evidencias/{tecnico}', [GpsController::class, 'evidences'])
                ->middleware('permission:orders.view')
                ->name('evidences');
        });

        // Aplicativo mobile (PWA) para técnicos externos: mesmo login e senha,
        // instalação direta no celular e envio do percurso GPS em tempo real.
        Route::get('campo', [GpsController::class, 'app'])
            ->middleware(['plan.feature:gps', 'permission:orders.view'])
            ->name('field.app');

        Route::post('campo/ordens/{ordem}/evidencia', [GpsController::class, 'storeEvidence'])
            ->middleware(['plan.feature:gps', 'permission:orders.execute,orders.update', 'throttle:20,1'])
            ->name('field.evidence.store');

        Route::post('campo/mensagens', [GpsController::class, 'storeMessage'])
            ->middleware(['plan.feature:gps', 'permission:orders.view', 'throttle:30,1'])
            ->name('field.messages.store');

        Route::post('campo/alertas/{alerta}/exibido', [GpsController::class, 'markAlertDisplayed'])
            ->middleware(['plan.feature:gps', 'permission:orders.view', 'throttle:30,1'])
            ->name('field.alerts.displayed');

        Route::post('campo/alertas/{alerta}/justificar', [GpsController::class, 'justifyAlert'])
            ->middleware(['plan.feature:gps', 'permission:orders.view', 'throttle:30,1'])
            ->name('field.alerts.justify');

        /*
         * O estoque se escreve por movimentação, não por campo de quantidade: a tela
         * que mostra o saldo é a de produtos (fase 11) e esta é o livro-caixa que o
         * formou. Registrar é `stock.move`; ajustar inventário é `stock.adjust`, o
         * degrau de quem responde pelo saldo da empresa — dentro do controlador cada
         * tipo responde pela sua, porque a rota não sabe qual tipo foi escolhido.
         */
        Route::prefix('estoque')->name('movements.')->middleware('plan.feature:stock')->group(function () {
            Route::get('/', [MovementController::class, 'index'])
                ->middleware('permission:stock.view')
                ->name('index');

            Route::get('exportar', [MovementController::class, 'export'])
                ->middleware('permission:stock.export')
                ->name('export');

            Route::middleware('permission:stock.move,stock.adjust')->group(function () {
                Route::get('registrar', [MovementController::class, 'create'])->name('create');
                Route::post('/', [MovementController::class, 'store'])->name('store');
            });
        });

        /*
         * O financeiro não tem campo de estado: `status` é a soma dos pagamentos lida do
         * banco, então o que se roteia aqui é dinheiro e decisão, nunca "marcar como
         * pago". Registrar o PIX é `financial.create` (o escritório digita, o estado vem
         * junto); estornar e cancelar são `financial.approve`, porque desfazer o que já
         * entrou no caixa é responsabilidade de outro degrau; excluir a ficha fica com o
         * administrador, e só alcança conta sem pagamento.
         */
        Route::prefix('financeiro')->name('financial.')->middleware('plan.feature:financial')->group(function () {
            // Literal antes de parametrizado: `financeiro/nova` e `financeiro/exportar`
            // são telas, não a ficha do lançamento de código "nova".
            Route::middleware('permission:financial.view')->group(function () {
                Route::get('/', [FinancialRecordController::class, 'index'])->name('index');

                Route::get('exportar', [FinancialRecordController::class, 'export'])
                    ->middleware('permission:financial.export')
                    ->name('export');
            });

            Route::middleware('permission:financial.create')->group(function () {
                Route::get('nova', [FinancialRecordController::class, 'create'])->name('create');
                Route::post('/', [FinancialRecordController::class, 'store'])->name('store');
                Route::post('{registro}/pagamentos', [PaymentController::class, 'store'])->name('payments.store');
            });

            Route::middleware('permission:financial.update')->group(function () {
                Route::get('{registro}/editar', [FinancialRecordController::class, 'edit'])->name('edit');
                Route::put('{registro}', [FinancialRecordController::class, 'update'])->name('update');
            });

            Route::middleware('permission:financial.approve')->group(function () {
                Route::delete('{registro}/pagamentos/{pagamento}', [PaymentController::class, 'destroy'])->name('payments.destroy');
                Route::patch('{registro}/cancelar', [FinancialRecordController::class, 'cancel'])->name('cancel');
                Route::patch('{registro}/reabrir', [FinancialRecordController::class, 'reopen'])->name('reopen');
            });

            Route::middleware('permission:financial.delete')->group(function () {
                Route::delete('{registro}', [FinancialRecordController::class, 'destroy'])->name('destroy');
                Route::patch('{registro}/restaurar', [FinancialRecordController::class, 'restore'])->name('restore');
            });

            Route::get('{registro}', [FinancialRecordController::class, 'show'])
                ->middleware('permission:financial.view')
                ->name('show');
        });

        Route::prefix('chamados')->name('tickets.')->middleware('plan.feature:tickets')->group(function () {
            // Literal antes de parametrizado: `chamados/novo` é a tela de abertura, não
            // a ficha do chamado de código "novo".
            Route::middleware('permission:tickets.view')->group(function () {
                Route::get('/', [TicketController::class, 'index'])->name('index');

                Route::get('exportar', [TicketController::class, 'export'])
                    ->middleware('permission:tickets.export')
                    ->name('export');

                // Responder é continuar a conversa que se tem o direito de ler: todos os
                // papéis do módulo podem, inclusive a conta de cliente.
                Route::post('{chamado}/notas', [TicketCommentController::class, 'store'])->name('comments.store');
            });

            Route::middleware('permission:tickets.create')->group(function () {
                Route::get('novo', [TicketController::class, 'create'])->name('create');
                Route::post('/', [TicketController::class, 'store'])->name('store');
            });

            Route::middleware('permission:tickets.update')->group(function () {
                Route::get('{chamado}/editar', [TicketController::class, 'edit'])->name('edit');
                Route::put('{chamado}', [TicketController::class, 'update'])->name('update');
            });

            // `tickets.execute` é quem conduz a máquina de estados do chamado: escritório e
            // campo. A conta de cliente lê a carteira e responde, mas não move estado — por
            // isso a rota não aceita `tickets.view`. Dentro do controlador, resolver e fechar
            // ainda pedem `tickets.close`, que é decisão de encerramento.
            Route::put('{chamado}/estado', [TicketController::class, 'mudarStatus'])
                ->middleware('permission:tickets.execute')
                ->name('status');

            Route::get('{chamado}', [TicketController::class, 'show'])
                ->middleware('permission:tickets.view')
                ->name('show');
        });

        Route::prefix('agenda')->name('agenda.')->middleware('plan.feature:agenda')->group(function () {
            // Literal antes de parametrizado: `agenda/nova` é a tela de marcação, não a
            // ficha do compromisso de código "nova". `eventos` é o JSON do calendário.
            Route::middleware('permission:agenda.view')->group(function () {
                Route::get('/', [AgendaController::class, 'index'])->name('index');
                Route::get('eventos', [AgendaController::class, 'feed'])->name('feed');
            });

            Route::middleware('permission:agenda.create')->group(function () {
                Route::get('nova', [AgendaController::class, 'create'])->name('create');
                Route::post('/', [AgendaController::class, 'store'])->name('store');
            });

            // Mover a janela no quadro é editar a agenda: `agenda.update` segura o
            // arraste, o PATCH e a mudança de estado, e a técnica vê sem poder mover.
            Route::middleware('permission:agenda.update')->group(function () {
                Route::get('{compromisso}/editar', [AgendaController::class, 'edit'])->name('edit');
                Route::put('{compromisso}', [AgendaController::class, 'update'])->name('update');
                Route::put('{compromisso}/estado', [AgendaController::class, 'mudarStatus'])->name('status');
                Route::patch('{compromisso}/janela', [AgendaController::class, 'reagendar'])->name('reschedule');
            });

            Route::delete('{compromisso}', [AgendaController::class, 'destroy'])
                ->middleware('permission:agenda.delete')
                ->name('destroy');

            Route::get('{compromisso}', [AgendaController::class, 'show'])
                ->middleware('permission:agenda.view')
                ->name('show');
        });

        /*
         * Os fechamentos de período leem `reports.view`, e cada tela pede ainda a
         * permissão de leitura do módulo que resume: o fechado de financeiro não sai
         * para quem não lê a carteira. Exportar é um degrau acima (`reports.export`),
         * porque o arquivo atravessa a fronteira da empresa numa planilha anexada.
         *
         * A rota parametrizada de exportação é constrained às quatro chaves do
         * catálogo: `relatorios/{qualquer-coisa}/exportar` responde 404 em vez de
         * montar uma agregação que não existe.
         */
        Route::prefix('relatorios')->name('reports.')->middleware(['plan.feature:reports', 'permission:reports.view', 'throttle:reports'])->group(function () {
            Route::get('/', [ReportController::class, 'index'])->name('index');

            Route::get('financeiro', [ReportController::class, 'financeiro'])->name('financeiro');
            Route::get('operacao', [ReportController::class, 'operacao'])->name('operacao');
            Route::get('chamados', [ReportController::class, 'chamados'])->name('chamados');
            Route::get('estoque', [ReportController::class, 'estoque'])->name('estoque');

            Route::get('{relatorio}/exportar', [ReportController::class, 'export'])
                ->where('relatorio', 'financeiro|operacao|chamados|estoque')
                ->middleware(['permission:reports.export', 'throttle:exports'])
                ->name('export');
        });

        /*
         * A bandeja é da conta, não do papel: `notifications.view` abre a tela para
         * qualquer perfil — inclusive o de cliente — e quem separa as caixas é a
         * coluna `user_id` na consulta do servidor. Marcar lida escreve, então vem
         * em POST com CSRF; e o PATCH parametrizado só existe depois do literal,
         * porque `todas-lidas` é botão, não id de aviso.
         */
        Route::prefix('notificacoes')->name('notifications.')->group(function () {
            Route::middleware('permission:notifications.view')->group(function () {
                Route::get('/', [NotificationController::class, 'index'])->name('index');

                Route::patch('todas-lidas', [NotificationController::class, 'marcarTodos'])->name('mark-all');

                Route::patch('{aviso}/lida', [NotificationController::class, 'marcar'])->name('mark');
            });
        });

        Route::prefix('clientes')->name('clients.')->group(function () {
            // Literal antes de parametrizado: `clientes/novo` precisa ser lido como
            // "tela de cadastro", não como a ficha do cliente de código "novo".
            Route::middleware('permission:clients.view')->group(function () {
                Route::get('/', [ClientController::class, 'index'])->name('index');
                Route::get('exportar', [ClientController::class, 'export'])
                    ->middleware('permission:clients.export')
                    ->name('export');
            });

            Route::middleware('permission:clients.create')->group(function () {
                Route::get('novo', [ClientController::class, 'create'])->name('create');
                Route::post('/', [ClientController::class, 'store'])->name('store');
            });

            Route::middleware('permission:clients.update')->group(function () {
                Route::get('{cliente}/editar', [ClientController::class, 'edit'])->name('edit');
                Route::put('{cliente}', [ClientController::class, 'update'])->name('update');
                Route::post('{cliente}/contatos', [ClientContactController::class, 'store'])->name('contacts.store');
                Route::put('{cliente}/contatos/{contato}', [ClientContactController::class, 'update'])->name('contacts.update');
                Route::post('{cliente}/enderecos', [AddressController::class, 'store'])->name('addresses.store');
                Route::put('{cliente}/enderecos/{endereco}', [AddressController::class, 'update'])->name('addresses.update');
            });

            Route::middleware('permission:clients.delete')->group(function () {
                Route::delete('{cliente}', [ClientController::class, 'destroy'])->name('destroy');
                Route::patch('{cliente}/restaurar', [ClientController::class, 'restore'])->name('restore');
                Route::delete('{cliente}/contatos/{contato}', [ClientContactController::class, 'destroy'])->name('contacts.destroy');
                Route::delete('{cliente}/enderecos/{endereco}', [AddressController::class, 'destroy'])->name('addresses.destroy');
            });

            Route::get('{cliente}', [ClientController::class, 'show'])
                ->middleware('permission:clients.view')
                ->name('show');
        });

        Route::prefix('tecnicos')->name('technicians.')->group(function () {
            Route::middleware('permission:technicians.view')->group(function () {
                Route::get('/', [TechnicianController::class, 'index'])->name('index');
            });

            Route::middleware('permission:technicians.create')->group(function () {
                Route::get('novo', [TechnicianController::class, 'create'])->name('create');
                Route::post('/', [TechnicianController::class, 'store'])->name('store');
            });

            Route::middleware('permission:technicians.update')->group(function () {
                Route::get('{tecnico}/editar', [TechnicianController::class, 'edit'])->name('edit');
                Route::put('{tecnico}', [TechnicianController::class, 'update'])->name('update');
                Route::post('{tecnico}/enderecos', [TechnicianAddressController::class, 'store'])->name('addresses.store');
                Route::put('{tecnico}/enderecos/{endereco}', [TechnicianAddressController::class, 'update'])->name('addresses.update');
            });

            Route::middleware('permission:technicians.delete')->group(function () {
                Route::delete('{tecnico}', [TechnicianController::class, 'destroy'])->name('destroy');
                Route::delete('{tecnico}/enderecos/{endereco}', [TechnicianAddressController::class, 'destroy'])->name('addresses.destroy');
                Route::patch('{tecnico}/restaurar', [TechnicianController::class, 'restore'])->name('restore');
            });

            Route::get('{tecnico}', [TechnicianController::class, 'show'])
                ->middleware('permission:technicians.view')
                ->name('show');
        });

        Route::prefix('equipes')->name('teams.')->group(function () {
            Route::get('/', [TeamController::class, 'index'])
                ->middleware('permission:teams.view')
                ->name('index');

            Route::middleware('permission:teams.create')->group(function () {
                Route::get('nova', [TeamController::class, 'create'])->name('create');
                Route::post('/', [TeamController::class, 'store'])->name('store');
            });

            Route::middleware('permission:teams.update')->group(function () {
                Route::get('{equipe}/editar', [TeamController::class, 'edit'])->name('edit');
                Route::put('{equipe}', [TeamController::class, 'update'])->name('update');
                Route::post('{equipe}/membros', [TeamController::class, 'adicionarMembro'])->name('members.store');
                Route::delete('{equipe}/membros/{tecnico}', [TeamController::class, 'liberarMembro'])->name('members.destroy');
            });

            Route::middleware('permission:teams.delete')->group(function () {
                Route::delete('{equipe}', [TeamController::class, 'destroy'])->name('destroy');
            });

            Route::get('{equipe}', [TeamController::class, 'show'])
                ->middleware('permission:teams.view')
                ->name('show');
        });

        // A especialidade é competência de técnico: quem enxerga a escala mexe aqui.
        Route::prefix('especialidades')->name('specialties.')->group(function () {
            Route::get('/', [SpecialtyController::class, 'index'])
                ->middleware('permission:technicians.view')
                ->name('index');

            Route::post('/', [SpecialtyController::class, 'store'])
                ->middleware('permission:technicians.create')
                ->name('store');

            Route::put('{especialidade}', [SpecialtyController::class, 'update'])
                ->middleware('permission:technicians.update')
                ->name('update');

            Route::delete('{especialidade}', [SpecialtyController::class, 'destroy'])
                ->middleware('permission:technicians.delete')
                ->name('destroy');
        });

        Route::prefix('servicos')->name('services.')->group(function () {
            Route::get('/', [ServiceController::class, 'index'])
                ->middleware('permission:services.view')
                ->name('index');

            Route::middleware('permission:services.create')->group(function () {
                Route::get('novo', [ServiceController::class, 'create'])->name('create');
                Route::post('/', [ServiceController::class, 'store'])->name('store');
            });

            Route::middleware('permission:services.update')->group(function () {
                Route::get('{servico}/editar', [ServiceController::class, 'edit'])->name('edit');
                Route::put('{servico}', [ServiceController::class, 'update'])->name('update');
            });

            Route::middleware('permission:services.delete')->group(function () {
                Route::delete('{servico}', [ServiceController::class, 'destroy'])->name('destroy');
                Route::patch('{servico}/restaurar', [ServiceController::class, 'restore'])->name('restore');
            });

            Route::get('{servico}', [ServiceController::class, 'show'])
                ->middleware('permission:services.view')
                ->name('show');
        });

        Route::prefix('produtos')->name('products.')->group(function () {
            Route::get('/', [ProductController::class, 'index'])
                ->middleware('permission:products.view')
                ->name('index');

            Route::middleware('permission:products.create')->group(function () {
                Route::get('novo', [ProductController::class, 'create'])->name('create');
                Route::post('/', [ProductController::class, 'store'])->name('store');
            });

            Route::middleware('permission:products.update')->group(function () {
                Route::get('{produto}/editar', [ProductController::class, 'edit'])->name('edit');
                Route::put('{produto}', [ProductController::class, 'update'])->name('update');
            });

            Route::middleware('permission:products.delete')->group(function () {
                Route::delete('{produto}', [ProductController::class, 'destroy'])->name('destroy');
                Route::patch('{produto}/restaurar', [ProductController::class, 'restore'])->name('restore');
            });

            Route::get('{produto}', [ProductController::class, 'show'])
                ->middleware('permission:products.view')
                ->name('show');
        });

        // A categoria agrupa serviço, então quem cuida do catálogo de serviços cuida dela.
        Route::prefix('categorias-de-servico')->name('categories.')->group(function () {
            Route::get('/', [ServiceCategoryController::class, 'index'])
                ->middleware('permission:services.view')
                ->name('index');

            Route::post('/', [ServiceCategoryController::class, 'store'])
                ->middleware('permission:services.create')
                ->name('store');

            Route::put('{categoria}', [ServiceCategoryController::class, 'update'])
                ->middleware('permission:services.update')
                ->name('update');

            Route::delete('{categoria}', [ServiceCategoryController::class, 'destroy'])
                ->middleware('permission:services.delete')
                ->name('destroy');
        });

        /*
         * A folha de ponto do acesso. A permissão da rota abre a porta; quem decide
         * se o papel cabe na mão do editor é o controle — ninguém concede o que não
         * tem, e a conta raiz não passa por tela nenhuma, nem pela do administrador.
         * `novo` vem antes de `{conta}` por motivo de despacho, não de estética:
         * a rota literal precisa ser lida como tela de cadastro, não como id.
         */
        Route::prefix('usuarios')->name('users.')->group(function () {
            Route::middleware('permission:users.view')->group(function () {
                Route::get('/', [UserController::class, 'index'])->name('index');
            });

            Route::middleware('permission:users.create')->group(function () {
                Route::get('novo', [UserController::class, 'create'])->name('create');
                Route::post('/', [UserController::class, 'store'])->name('store');
            });

            Route::middleware('permission:users.update')->group(function () {
                Route::get('{conta}/editar', [UserController::class, 'edit'])->name('edit');
                Route::put('{conta}', [UserController::class, 'update'])->name('update');
            });

            Route::delete('{conta}', [UserController::class, 'destroy'])
                ->middleware('permission:users.delete')
                ->name('destroy');

            Route::get('{conta}', [UserController::class, 'show'])
                ->middleware('permission:users.view')
                ->name('show');
        });

        /*
         * Os papéis: a listagem e a ficha são leitura (`roles.view` — o supervisor
         * enxerga o alcance de cada tipo de acesso sem poder desenhá-lo); criar,
         * editar e excluir papel personalizado são degrau de administrador, e os
         * cinco de sistema respondem 403 na cara de quem tentar mexer por tela.
         */
        Route::prefix('papeis')->name('roles.')->group(function () {
            Route::middleware('permission:roles.view')->group(function () {
                Route::get('/', [RoleController::class, 'index'])->name('index');
            });

            Route::middleware('permission:roles.create')->group(function () {
                Route::get('novo', [RoleController::class, 'create'])->name('create');
                Route::post('/', [RoleController::class, 'store'])->name('store');
            });

            Route::middleware('permission:roles.update')->group(function () {
                Route::get('{papel}/editar', [RoleController::class, 'edit'])->name('edit');
                Route::put('{papel}', [RoleController::class, 'update'])->name('update');
            });

            Route::delete('{papel}', [RoleController::class, 'destroy'])
                ->middleware('permission:roles.delete')
                ->name('destroy');

            Route::get('{papel}', [RoleController::class, 'show'])
                ->middleware('permission:roles.view')
                ->name('show');
        });

        /*
         * A casa em ordem. `settings.view` abre a tela para leitura — o supervisor
         * precisa saber qual raio o check-in aceita antes de cobrar o time por
         * causa dele; `settings.manage` é o degrau de administrador que encosta em
         * qualquer valor. Perfil, operação e varredura saem todos pelo mesmo
         * PUT porque configuração não é registro: é a opinião de uma empresa só,
         * gravada chave a chave no mesmo carimbo de auditoria.
         */
        Route::prefix('configuracoes')->name('settings.')->group(function () {
            Route::get('/', [SettingController::class, 'index'])
                ->middleware('permission:settings.view')
                ->name('index');

            Route::put('/', [SettingController::class, 'update'])
                ->middleware(['permission:settings.manage', 'throttle:uploads'])
                ->name('update');

            /*
             * O back‑up individual vive no mesmo perfil. Ler e baixar acompanham
             * `settings.view`; gravar e restaurar exigem `settings.manage`, o mesmo
             * degrau que altera a configuração que está sendo protegida.
             */
            Route::post('backups', [BackupController::class, 'store'])
                ->middleware(['permission:settings.manage', 'throttle:backups'])
                ->name('backups.store');

            Route::get('backups/{backup}/download', [BackupController::class, 'download'])
                ->middleware(['permission:settings.view', 'throttle:exports'])
                ->name('backups.download');

            Route::post('backups/{backup}/restore', [BackupController::class, 'restore'])
                ->middleware(['permission:settings.manage', 'throttle:backups'])
                ->name('backups.restore');
        });

        /*
         * A trilha por tela: `audit.view` é o degrau da gestão — o supervisor lê a
         * história da casa, o administrador também. Exportar tem degrau próprio
         * (`audit.export`) porque CSV sai do prédio, e sai da mesma consulta
         * filtrada da listagem. Rota de escrita não existe de propósito: o que foi
         * registrado aqui não se renegocia depois.
         */
        Route::prefix('auditoria')->name('audit.')->middleware('plan.feature:audit')->group(function () {
            Route::get('/exportar', [AuditController::class, 'export'])
                ->middleware('permission:audit.export')
                ->name('export');

            Route::get('/', [AuditController::class, 'index'])
                ->middleware('permission:audit.view')
                ->name('index');

            Route::get('/{ato}', [AuditController::class, 'show'])
                ->middleware('permission:audit.view')
                ->name('show');
        });

        /*
         * A estrutura da empresa. O degrau de leitura abre organograma e listagens para
         * gestão; escrever filial, setor, cargo ou vínculo é de administrador. A rota
         * literária `nova` vem antes do parâmetro para não ser lida como uma ficha.
         */
        Route::prefix('organizacao')->name('organization.')->middleware('plan.feature:organization')->group(function () {
            Route::middleware('permission:organization.view')->group(function () {
                Route::get('/', [OrganizationController::class, 'index'])->name('index');

                Route::prefix('filiais')->name('branches.')->group(function () {
                    Route::get('/', [BranchController::class, 'index'])->name('index');

                    Route::middleware('permission:organization.create')->group(function () {
                        Route::get('nova', [BranchController::class, 'create'])->name('create');
                        Route::post('/', [BranchController::class, 'store'])->name('store');
                    });

                    Route::middleware('permission:organization.update')->group(function () {
                        Route::get('{filial}/editar', [BranchController::class, 'edit'])->name('edit');
                        Route::put('{filial}', [BranchController::class, 'update'])->name('update');
                    });

                    Route::delete('{filial}', [BranchController::class, 'destroy'])
                        ->middleware('permission:organization.delete')
                        ->name('destroy');

                    Route::get('{filial}', [BranchController::class, 'show'])->name('show');
                });

                Route::prefix('setores')->name('departments.')->group(function () {
                    Route::get('/', [DepartmentController::class, 'index'])->name('index');

                    Route::middleware('permission:organization.create')->group(function () {
                        Route::get('nova', [DepartmentController::class, 'create'])->name('create');
                        Route::post('/', [DepartmentController::class, 'store'])->name('store');
                    });

                    Route::middleware('permission:organization.update')->group(function () {
                        Route::get('{setor}/editar', [DepartmentController::class, 'edit'])->name('edit');
                        Route::put('{setor}', [DepartmentController::class, 'update'])->name('update');
                    });

                    Route::delete('{setor}', [DepartmentController::class, 'destroy'])
                        ->middleware('permission:organization.delete')
                        ->name('destroy');

                    Route::get('{setor}', [DepartmentController::class, 'show'])->name('show');
                });

                Route::prefix('cargos')->name('positions.')->group(function () {
                    Route::get('/', [PositionController::class, 'index'])->name('index');

                    Route::middleware('permission:organization.create')->group(function () {
                        Route::get('nova', [PositionController::class, 'create'])->name('create');
                        Route::post('/', [PositionController::class, 'store'])->name('store');
                    });

                    Route::middleware('permission:organization.update')->group(function () {
                        Route::get('{cargo}/editar', [PositionController::class, 'edit'])->name('edit');
                        Route::put('{cargo}', [PositionController::class, 'update'])->name('update');
                    });

                    Route::delete('{cargo}', [PositionController::class, 'destroy'])
                        ->middleware('permission:organization.delete')
                        ->name('destroy');

                    Route::get('{cargo}', [PositionController::class, 'show'])->name('show');
                });

                Route::prefix('vinculos')->name('employments.')->group(function () {
                    Route::get('/', [EmploymentController::class, 'index'])->name('index');

                    Route::middleware('permission:organization.create')->group(function () {
                        Route::get('novo', [EmploymentController::class, 'create'])->name('create');
                        Route::post('/', [EmploymentController::class, 'store'])->name('store');
                    });

                    Route::middleware('permission:organization.update')->group(function () {
                        Route::get('{vinculo}/editar', [EmploymentController::class, 'edit'])->name('edit');
                        Route::put('{vinculo}', [EmploymentController::class, 'update'])->name('update');
                    });

                    // DELETE aqui encerra a passagem; não existe exclusão de vínculo.
                    Route::delete('{vinculo}', [EmploymentController::class, 'destroy'])
                        ->middleware('permission:organization.delete')
                        ->name('destroy');

                    Route::get('{vinculo}', [EmploymentController::class, 'show'])->name('show');
                });
            });
        });
    }); // fim do grupo subscribed
});
