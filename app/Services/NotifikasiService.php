<?php

namespace App\Services;

use App\Models\Notifikasi;
use App\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class NotifikasiService
{
    /**
     * Kirim notifikasi ke user tertentu (database + Web Push Notification PWA)
     *
     * @param int $userId
     * @param string $judul
     * @param string $pesan
     * @param string $tipe
     * @param string|null $tautan
     * @return Notifikasi
     */
    public static function kirim(
        int $userId,
        string $judul,
        string $pesan,
        string $tipe = 'info',
        ?string $tautan = null
    ): Notifikasi {
        $notifikasi = Notifikasi::create([
            'user_id'   => $userId,
            'judul'     => $judul,
            'pesan'     => $pesan,
            'tipe'      => $tipe,
            'tautan'    => $tautan,
            'is_dibaca' => false,
        ]);

        self::kirimWebPush($userId, $judul, $pesan, $tautan ?? '/wali/notifikasi');

        return $notifikasi;
    }

    /**
     * Mengirim Web Push Notification (VAPID) ke perangkat yang berlangganan
     */
    protected static function kirimWebPush(int $userId, string $judul, string $pesan, string $tautan): void
    {
        $publicKey  = config('webpush.vapid.public_key');
        $privateKey = config('webpush.vapid.private_key');

        if (! $publicKey || ! $privateKey) {
            return;
        }

        $subscriptions = PushSubscription::where('user_id', $userId)->get();
        if ($subscriptions->isEmpty()) {
            return;
        }

        try {
            $auth = [
                'VAPID' => [
                    'subject'    => config('webpush.vapid.subject', 'mailto:admin@sdmuhsleman.sch.id'),
                    'publicKey'  => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ];

            $webPush = new WebPush($auth);
            $payload = json_encode([
                'title' => $judul,
                'body'  => $pesan,
                'icon'  => '/icons/icon-192.png',
                'badge' => '/icons/icon-192.png',
                'url'   => $tautan,
            ]);

            foreach ($subscriptions as $sub) {
                $subscription = Subscription::create([
                    'endpoint'        => $sub->endpoint,
                    'publicKey'       => $sub->public_key,
                    'authToken'       => $sub->auth_token,
                    'contentEncoding' => $sub->content_encoding ?: 'aes128gcm',
                ]);

                $webPush->queueNotification($subscription, $payload);
            }

            foreach ($webPush->flush() as $report) {
                if (! $report->isSuccess() && $report->isSubscriptionExpired()) {
                    PushSubscription::where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Web Push gagal dikirim: ' . $e->getMessage());
        }
    }
}
