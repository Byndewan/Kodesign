<?php

use App\Models\Client;
use App\Models\ClientProject;
use App\Models\User;
use App\Realtime\Realtime;
use Illuminate\Support\Facades\Broadcast;

/*
| Otorisasi channel untuk ADMIN (login via sesi, endpoint /broadcasting/auth).
| Pengunjung memakai endpoint terpisah: RealtimeAuthController (token chat).
*/

// Notifikasi & data admin (chat baru, pesan masuk, perubahan konten).
Broadcast::channel('admin', fn (User $user) => true);

// Percakapan chat tertentu — admin boleh membuka semua.
Broadcast::channel('chat.{publicId}', fn (User $user, string $publicId) => true);

// Project klien: semua founder, atau klien pemilik project (portal).
Broadcast::channel('client-project.{projectId}', function (User|Client $user, int $projectId) {
    if ($user instanceof User) {
        return $user->is_active;
    }

    return ClientProject::query()->whereKey($projectId)->where('client_id', $user->id)->exists();
}, ['guards' => ['web', 'client']]);

// Tagihan klien (invoice & pembayaran): semua founder aktif, atau klien itu sendiri.
Broadcast::channel('client.{clientId}', function (User|Client $user, int $clientId) {
    return $user instanceof User ? $user->is_active : $user->id === $clientId;
}, ['guards' => ['web', 'client']]);

// Presence: siapa yang sedang online (admin & pengunjung).
Broadcast::channel(Realtime::PRESENCE_CHANNEL, fn (User $user) => [
    'id' => 'admin-'.$user->id,
    'type' => 'admin',
    'name' => $user->name,
]);
