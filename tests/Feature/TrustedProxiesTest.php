<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustCloudflareIp;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    protected function tearDown(): void
    {
        TrustProxies::flushState();
        Request::setTrustedProxies([], 0);

        parent::tearDown();
    }

    public function test_x_forwarded_for_forjado_nao_burla_o_throttle_de_login(): void
    {
        $statuses = [];

        foreach (range(1, 12) as $tentativa) {
            $statuses[] = $this->withHeader('X-Forwarded-For', "203.0.113.{$tentativa}")
                ->post('/login', [
                    'email' => 'inexistente@exemplo.test',
                    'password' => 'senha-errada',
                ])
                ->status();
        }

        $this->assertSame(429, $statuses[10], 'A 11ª tentativa deve ser bloqueada pelo throttle.');
        $this->assertSame(429, $statuses[11], 'A 12ª tentativa deve continuar bloqueada com outro IP forjado.');
    }

    public function test_proxy_configurado_tem_o_ip_do_cabecalho_aceito(): void
    {
        // O middleware do bootstrap já rodou; configuramos o proxy confiável
        // antes de processar um novo Request, exatamente como em produção.
        TrustProxies::at(['127.0.0.1']);

        $request = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $request->headers->set('X-Forwarded-For', '203.0.113.77');

        (new TrustProxies)->handle($request, fn () => new Response);

        $this->assertSame('203.0.113.77', $request->ip());
    }

    public function test_configuracao_recusa_curinga_em_trusted_proxies(): void
    {
        $anteriorEnv = $_ENV['TRUSTED_PROXIES'] ?? null;
        $anteriorServer = $_SERVER['TRUSTED_PROXIES'] ?? null;

        $_ENV['TRUSTED_PROXIES'] = '*';
        $_SERVER['TRUSTED_PROXIES'] = '*';
        putenv('TRUSTED_PROXIES=*');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('TRUSTED_PROXIES=* não é permitido');

        try {
            require __DIR__.'/../../config/deploy.php';
        } finally {
            putenv('TRUSTED_PROXIES');

            if ($anteriorEnv === null) {
                unset($_ENV['TRUSTED_PROXIES']);
            } else {
                $_ENV['TRUSTED_PROXIES'] = $anteriorEnv;
            }

            if ($anteriorServer === null) {
                unset($_SERVER['TRUSTED_PROXIES']);
            } else {
                $_SERVER['TRUSTED_PROXIES'] = $anteriorServer;
            }
        }
    }

    public function test_cf_connecting_ip_forjado_e_ignorado_quando_cloudflare_desativada(): void
    {
        config()->set('deploy.cloudflare.enabled', false);
        config()->set('deploy.cloudflare.origin_secret', '');

        $statuses = [];
        foreach (range(1, 12) as $tentativa) {
            $statuses[] = $this->withHeader('CF-Connecting-IP', "198.51.100.{$tentativa}")
                ->post('/login', [
                    'email' => 'inexistente@exemplo.test',
                    'password' => 'senha-errada',
                ])
                ->status();
        }

        $this->assertSame(429, $statuses[10], 'Sem CLOUDFLARE_PROXY_ENABLED=true, CF-Connecting-IP não pode burlar o throttle.');
        $this->assertSame(429, $statuses[11]);
    }

    public function test_cloudflare_com_origin_secret_aceita_apenas_segredo_valido(): void
    {
        config()->set('deploy.cloudflare.enabled', true);
        config()->set('deploy.cloudflare.origin_secret', 'segredo-cloudflare-de-teste-64hex');
        config()->set('deploy.cloudflare.origin_header', 'X-CF-Origin-Verify');

        // Segredo ausente ou errado: ignora CF-Connecting-IP.
        $semSegredo = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '192.0.2.10']);
        $semSegredo->headers->set('CF-Connecting-IP', '203.0.113.55');
        (new TrustCloudflareIp)->handle($semSegredo, fn () => new Response);
        $this->assertSame('192.0.2.10', $semSegredo->ip());

        $segredoErrado = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '192.0.2.10']);
        $segredoErrado->headers->set('CF-Connecting-IP', '203.0.113.55');
        $segredoErrado->headers->set('X-CF-Origin-Verify', 'errado');
        (new TrustCloudflareIp)->handle($segredoErrado, fn () => new Response);
        $this->assertSame('192.0.2.10', $segredoErrado->ip());

        // Segredo válido + IP público: aceita o IP real.
        $valido = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '192.0.2.10']);
        $valido->headers->set('CF-Connecting-IP', '8.8.4.4');
        $valido->headers->set('X-CF-Origin-Verify', 'segredo-cloudflare-de-teste-64hex');
        (new TrustCloudflareIp)->handle($valido, fn () => new Response);
        $this->assertSame('8.8.4.4', $valido->ip());
    }

    public function test_cloudflare_sem_origin_secret_exige_trusted_proxy_e_rejeita_ip_privado(): void
    {
        config()->set('deploy.cloudflare.enabled', true);
        config()->set('deploy.cloudflare.origin_secret', '');

        TrustProxies::at(['127.0.0.1']);

        // Proxy não confiável: ignora CF-Connecting-IP.
        $naoConfiado = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '198.51.100.99']);
        $naoConfiado->headers->set('CF-Connecting-IP', '203.0.113.88');
        (new TrustProxies)->handle($naoConfiado, fn ($r) => (new TrustCloudflareIp)->handle($r, fn () => new Response));
        $this->assertSame('198.51.100.99', $naoConfiado->ip());

        // Proxy confiável com IP privado/loopback: ignora.
        $ipPrivado = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $ipPrivado->headers->set('CF-Connecting-IP', '10.0.0.5');
        (new TrustProxies)->handle($ipPrivado, fn ($r) => (new TrustCloudflareIp)->handle($r, fn () => new Response));
        $this->assertSame('127.0.0.1', $ipPrivado->ip());

        $ipLoopback = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $ipLoopback->headers->set('CF-Connecting-IP', '127.0.0.1');
        (new TrustProxies)->handle($ipLoopback, fn ($r) => (new TrustCloudflareIp)->handle($r, fn () => new Response));
        $this->assertSame('127.0.0.1', $ipLoopback->ip());

        // Proxy confiável com IP público válido: aceita (usando IP público não reservado RFC 5737).
        $confiado = Request::create('/', 'GET', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $confiado->headers->set('CF-Connecting-IP', '8.8.8.8');
        (new TrustProxies)->handle($confiado, fn ($r) => (new TrustCloudflareIp)->handle($r, fn () => new Response));
        $this->assertSame('8.8.8.8', $confiado->ip());
    }
}
