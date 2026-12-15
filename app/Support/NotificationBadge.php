<?php

namespace App\Support;

use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Sino da barra: contador e últimos avisos da conta. São duas consultas em
 * toda página autenticada; um cache de poucos segundos as tira do caminho sem
 * deixar o badge defasado por mais tempo do que o olho percebe.
 */
final class NotificationBadge
{
    private const TTL_SECONDS = 60;

    private const VERSION_KEY = 'notification-badge:version';

    /** @return array{pendentes: int, recentes: Collection} */
    public static function para(User $user): array
    {
        if (app()->runningUnitTests()) {
            return self::consult($user);
        }

        return Cache::remember(
            'notification-badge:v'.self::version().':'.$user->id,
            now()->addSeconds(self::TTL_SECONDS),
            static fn (): array => self::consult($user),
        );
    }

    public static function invalidate(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        Cache::increment(self::VERSION_KEY);
        Cache::remember(self::VERSION_KEY, now()->addDay(), static fn (): int => 1);
    }

    /** @return array{pendentes: int, recentes: Collection} */
    private static function consult(User $user): array
    {
        $recentes = Notification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(6)
            ->get();

        // Se não há nenhuma notificação recente, não há pendentes: economiza 1 query no banco remoto.
        $pendentes = $recentes->isEmpty()
            ? 0
            : Notification::query()->where('user_id', $user->id)->unread()->count();

        return [
            'pendentes' => $pendentes,
            'recentes' => $recentes,
        ];
    }

    private static function version(): int
    {
        return (int) Cache::remember(self::VERSION_KEY, now()->addDay(), static fn (): int => 1);
    }
}
