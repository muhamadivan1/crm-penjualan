<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Notifikasi di dalam aplikasi (disimpan di tabel `notifications`).
 * Menyimpan nama rute tujuan agar lonceng notifikasi bisa membuka deal / penawaran terkait.
 */
class CrmNotification extends Notification
{
    use Queueable;

    /**
     * @param  string  $kind  jenis notifikasi, mis. quotation_pending, deal_assigned
     * @param  array<string, mixed>  $routeParams
     */
    public function __construct(
        public string $kind,
        public string $title,
        public string $message,
        public string $routeName,
        public array $routeParams = [],
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'title' => $this->title,
            'message' => $this->message,
            'route' => $this->routeName,
            'params' => $this->routeParams,
        ];
    }
}
